<?php

namespace App\Models;

use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A booking. Prices and policy values are snapshots taken when it was made.
 *
 * @property int $id
 * @property string $number
 * @property string $public_id
 * @property int|null $customer_id
 * @property int $vehicle_class_id
 * @property int|null $vehicle_id
 * @property ReservationStatus $status
 * @property Carbon $pickup_at
 * @property Carbon $return_at
 * @property ReservationSource $source
 */
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory, HasUlids, LogsActivity, SoftDeletes;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'source' => ReservationSource::class,
            'pickup_at' => 'datetime',
            'return_at' => 'datetime',
            'checked_out_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'pickup_address' => 'array',
            'return_address' => 'array',
            'policy_snapshot' => 'array',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<VehicleClass, $this> */
    public function vehicleClass(): BelongsTo
    {
        return $this->belongsTo(VehicleClass::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return HasMany<ReservationAddon, $this> */
    public function addons(): HasMany
    {
        return $this->hasMany(ReservationAddon::class);
    }

    /**
     * Bookings that keep a car busy and overlap the window, with the turnaround buffer
     * after each rental: busy from pickup until return + buffer.
     *
     * @param  Builder<Reservation>  $query
     */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $from, \DateTimeInterface $until, int $bufferMinutes = 0): void
    {
        $query->whereIn('status', ReservationStatus::blockingValues())
            ->where('pickup_at', '<', Carbon::instance($until)->addMinutes($bufferMinutes))
            ->where('return_at', '>', Carbon::instance($from)->subMinutes($bufferMinutes));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logUnguarded()->logOnlyDirty()->dontLogEmptyChanges()
            ->logExcept(['policy_snapshot']);
    }
}
