<?php

namespace App\Models;

use App\Enums\DriverApprovalStatus;
use App\Enums\LicenseSide;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Throwable;

/**
 * Anyone who may drive. Date of birth and license number are encrypted; staff approve by hand (Policy 5).
 *
 * @property int $id
 * @property string $public_id
 * @property int|null $customer_id
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
 * @property string $date_of_birth
 * @property string|null $license_number
 * @property string|null $license_state
 * @property CarbonImmutable|null $license_expires_on
 * @property DriverApprovalStatus $approval_status
 * @property array<string, bool>|null $checklist
 * @property int|null $reviewed_by
 * @property CarbonImmutable|null $reviewed_at
 * @property string|null $rejection_reason
 * @property CarbonImmutable $created_at
 * @property-read Customer|null $customer
 * @property-read User|null $reviewer
 * @property-read Collection<int, LicenseImage> $licenseImages
 * @property-read Collection<int, Reservation> $reservations
 */
class Driver extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = ['id'];

    /** The checklist staff tick on the Driver check card (Figma 172:8267). */
    public const CHECKS = [
        'photo_clear' => 'Photo is clear and readable',
        'name_matches' => 'Name matches booking',
        'not_expired' => 'License not expired',
        'age_ok' => 'Driver age meets the rules',
    ];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'encrypted',
            'license_number' => 'encrypted',
            'license_expires_on' => 'immutable_date',
            'approval_status' => DriverApprovalStatus::class,
            'checklist' => 'array',
            'reviewed_at' => 'immutable_datetime',
            'matched_at_pickup_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function fullName(): string
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    public function initials(): string
    {
        return mb_strtoupper(mb_substr($this->first_name, 0, 1).mb_substr($this->last_name, 0, 1));
    }

    public function birthDate(): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($this->date_of_birth);
        } catch (Throwable) {
            return null;
        }
    }

    public function ageOn(CarbonImmutable $date): ?int
    {
        return $this->birthDate() ? (int) $this->birthDate()->diffInYears($date) : null;
    }

    public function maskedLicenseNumber(): ?string
    {
        return $this->license_number ? '•••• '.mb_substr($this->license_number, -4) : null;
    }

    /** Staff type the number from the license; stored encrypted, with a hash for look-ups. */
    public function setLicenseNumber(?string $number): void
    {
        $clean = $number === null ? '' : mb_strtoupper(trim(preg_replace('/\s+/', ' ', $number) ?? ''));
        $this->forceFill([
            'license_number' => $clean === '' ? null : $clean,
            'license_number_hash' => $clean === '' ? null : self::licenseHash($clean),
        ])->save();
    }

    public static function licenseHash(string $number): string
    {
        return hash_hmac('sha256', mb_strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $number) ?? ''), (string) config('app.key'));
    }

    public function image(LicenseSide $side): ?LicenseImage
    {
        return $this->licenseImages->first(fn (LicenseImage $i) => $i->side === $side && $i->purged_at === null);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return HasMany<LicenseImage, $this> */
    public function licenseImages(): HasMany
    {
        return $this->hasMany(LicenseImage::class)->latest('uploaded_at');
    }

    /** @return BelongsToMany<Reservation, $this> */
    public function reservations(): BelongsToMany
    {
        return $this->belongsToMany(Reservation::class, 'reservation_drivers')->withPivot(['role', 'fee_cents'])->withTimestamps();
    }

    /** Sensitive values (date of birth, license number) are never written to the activity log. */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['approval_status', 'checklist', 'reviewed_by', 'rejection_reason'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
