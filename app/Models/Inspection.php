<?php

namespace App\Models;

use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\PhotoAngle;
use App\Enums\SignatureRole;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A pickup or return inspection (paper page 3). Saved after every step so the iPad can resume.
 *
 * @property int $id
 * @property int $reservation_id
 * @property int|null $vehicle_id
 * @property InspectionType $type
 * @property InspectionStatus $status
 * @property int $current_step
 * @property int|null $odometer
 * @property string|null $odometer_photo_path
 * @property int|null $fuel_eighths
 * @property bool|null $all_good
 * @property bool|null $no_new_damage
 * @property int $reconditioning_cents
 * @property int|null $performed_by
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $charges_added_at
 * @property int|null $document_id
 * @property CarbonImmutable $created_at
 * @property-read Reservation $reservation
 * @property-read Vehicle|null $vehicle
 * @property-read User|null $performer
 * @property-read Document|null $document
 * @property-read Collection<int, InspectionResult> $results
 * @property-read Collection<int, InspectionDamage> $damages
 * @property-read Collection<int, InspectionPhoto> $photos
 * @property-read Collection<int, Signature> $signatures
 */
class Inspection extends Model
{
    use LogsActivity;

    public const STEPS = 5;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => InspectionType::class,
            'status' => InspectionStatus::class,
            'current_step' => 'integer',
            'odometer' => 'integer',
            'fuel_eighths' => 'integer',
            'all_good' => 'boolean',
            'no_new_damage' => 'boolean',
            'reconditioning_cents' => 'integer',
            'started_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'charges_added_at' => 'immutable_datetime',
        ];
    }

    public function isCompleted(): bool
    {
        return $this->status === InspectionStatus::Completed;
    }

    public function isReturn(): bool
    {
        return $this->type === InspectionType::Return;
    }

    /** Walk-around photos taken so far (the newest per angle counts). */
    public function walkaroundCount(): int
    {
        $angles = array_map(fn (PhotoAngle $a) => $a->value, PhotoAngle::required());

        return $this->photos->filter(fn (InspectionPhoto $p) => in_array($p->angle->value, $angles, true))->unique(fn (InspectionPhoto $p) => $p->angle->value)->count();
    }

    public function photoFor(PhotoAngle $angle): ?InspectionPhoto
    {
        return $this->photos->where('angle', $angle)->sortByDesc('id')->first();
    }

    /** @return Collection<int, InspectionDamage> */
    public function newDamages(): Collection
    {
        return $this->damages->where('is_new', true)->values();
    }

    public function signature(SignatureRole $role): ?Signature
    {
        return $this->signatures->first(fn (Signature $s) => $s->role === $role);
    }

    /** Fuel as the paper shows it: E, ¼, ½, ¾, F (eighths in between as n/8). */
    public static function fuelLabel(?int $eighths, bool $words = false): string
    {
        return match ($eighths) {
            null => '—',
            0 => $words ? 'Empty' : 'E',
            2 => '¼',
            4 => '½',
            6 => '¾',
            8 => $words ? 'Full' : 'F',
            default => "{$eighths}/8",
        };
    }

    /**
     * Where it stands, as the Inspections list shows it.
     *
     * @return array{label: string, tone: string, icon: string}
     */
    public function result(): array
    {
        $late = $this->isReturn() && ! $this->isCompleted() && $this->reservation->return_at->isPast();

        return match (true) {
            $this->isCompleted() && $this->newDamages()->isNotEmpty() => ['label' => 'New damage', 'tone' => 'danger', 'icon' => 'heroicon-o-exclamation-triangle'],
            $this->isCompleted() => ['label' => 'No issues', 'tone' => 'success', 'icon' => 'heroicon-o-check-circle'],
            $this->status === InspectionStatus::InProgress => ['label' => 'In progress', 'tone' => 'info', 'icon' => 'heroicon-o-clock'],
            $this->isReturn() => ['label' => $late ? 'Waiting · late' : 'Waiting', 'tone' => 'warning', 'icon' => 'heroicon-o-clock'],
            default => ['label' => 'To do', 'tone' => 'warning', 'icon' => 'heroicon-o-clock'],
        };
    }

    /** @return BelongsTo<Reservation, $this> */
    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<User, $this> */
    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return HasMany<InspectionResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(InspectionResult::class);
    }

    /** @return HasMany<InspectionDamage, $this> */
    public function damages(): HasMany
    {
        return $this->hasMany(InspectionDamage::class);
    }

    /** @return HasMany<InspectionPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(InspectionPhoto::class);
    }

    /** @return MorphMany<Signature, $this> */
    public function signatures(): MorphMany
    {
        return $this->morphMany(Signature::class, 'signable');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['status', 'current_step', 'odometer', 'fuel_eighths', 'all_good', 'no_new_damage', 'reconditioning_cents', 'completed_at', 'charges_added_at'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
