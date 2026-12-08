<?php

namespace App\Models;

use App\Enums\VehicleStatus;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One physical car.
 *
 * @property int $id
 * @property int $vehicle_class_id
 * @property string $unit_number
 * @property string $vin
 * @property string $plate
 * @property int $year
 * @property string $make
 * @property string $model
 * @property string|null $trim
 * @property string $color
 * @property string|null $body_type
 * @property int $seats
 * @property int $odometer
 * @property VehicleStatus $status
 * @property int|null $daily_rate_override_cents
 * @property int|null $acquisition_cost_cents
 * @property Carbon|null $acquired_on
 * @property-read VehicleClass $vehicleClass
 * @property-read Collection<int, VehiclePhoto> $photos
 */
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $guarded = ['id'];

    protected $attributes = ['status' => 'available', 'plate_state' => 'FL', 'fuel_type' => 'gasoline', 'odometer' => 0];

    protected function casts(): array
    {
        return [
            'status' => VehicleStatus::class,
            'year' => 'integer',
            'seats' => 'integer',
            'odometer' => 'integer',
            'daily_rate_override_cents' => 'integer',
            'acquisition_cost_cents' => 'integer',
            'acquired_on' => 'date',
        ];
    }

    /** @return BelongsTo<VehicleClass, $this> */
    public function vehicleClass(): BelongsTo
    {
        return $this->belongsTo(VehicleClass::class);
    }

    /** @return HasMany<VehiclePhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(VehiclePhoto::class)->orderByDesc('is_primary')->orderBy('sort');
    }

    /** @return HasMany<VehicleCost, $this> */
    public function costs(): HasMany
    {
        return $this->hasMany(VehicleCost::class)->latest('incurred_on');
    }

    /** @return HasMany<Reservation, $this> */
    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    /** @return HasMany<VehicleBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(VehicleBlock::class)->latest('starts_at');
    }

    public function title(): string
    {
        return "{$this->year} {$this->make} {$this->model}";
    }

    public function dailyRateCents(): int
    {
        return $this->daily_rate_override_cents ?? $this->vehicleClass->daily_rate_cents;
    }

    public function primaryPhotoUrl(): ?string
    {
        $photo = $this->photos->first();

        return $photo ? Storage::disk('public')->url($photo->path) : null;
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logExcept(['updated_at', 'created_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
