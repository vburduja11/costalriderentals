<?php

namespace App\Models;

use Database\Factories\ReservationHoldFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A car (and extras) kept for a customer while they check out (spec I2).
 *
 * @property int $id
 * @property string $public_id
 * @property int $vehicle_class_id
 * @property int|null $vehicle_id
 * @property Carbon $pickup_at
 * @property Carbon $return_at
 * @property int|null $pickup_location_id
 * @property int|null $return_location_id
 * @property string|null $pickup_zip
 * @property string|null $return_zip
 * @property string|null $pickup_address
 * @property string|null $return_address
 * @property array<int, int>|null $addons addon id => quantity
 * @property array<string, mixed>|null $details renter and drivers typed on step 3 (encrypted)
 * @property Carbon $expires_at
 * @property int|null $reservation_id
 * @property Carbon|null $released_at
 * @property-read VehicleClass $vehicleClass
 * @property-read Location|null $pickupPlace
 * @property-read Location|null $returnPlace
 */
class ReservationHold extends Model
{
    /** @use HasFactory<ReservationHoldFactory> */
    use HasFactory, HasUlids;

    use MassPrunable;

    protected $guarded = ['id'];

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return [
            'pickup_at' => 'datetime',
            'return_at' => 'datetime',
            'expires_at' => 'datetime',
            'released_at' => 'datetime',
            'addons' => 'array',
            'details' => 'encrypted:array',
        ];
    }

    /** @return BelongsTo<VehicleClass, $this> */
    public function vehicleClass(): BelongsTo
    {
        return $this->belongsTo(VehicleClass::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function pickupPlace(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'pickup_location_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function returnPlace(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'return_location_id');
    }

    /** @return array<int, int> addon id => quantity */
    public function addonQuantities(): array
    {
        return array_map('intval', $this->addons ?? []);
    }

    public function minutesLeft(): int
    {
        return max(0, (int) ceil(now()->diffInSeconds($this->expires_at, false) / 60));
    }

    public function isLive(): bool
    {
        return $this->released_at === null && $this->reservation_id === null && $this->expires_at->isFuture();
    }

    /**
     * Holds still keeping a car: not released, not yet a booking, not expired.
     *
     * @param  Builder<ReservationHold>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('released_at')->whereNull('reservation_id')->where('expires_at', '>', now());
    }

    /** @param  Builder<ReservationHold>  $query */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $from, \DateTimeInterface $until, int $bufferMinutes = 0): void
    {
        $query->where('pickup_at', '<', Carbon::instance($until)->addMinutes($bufferMinutes))
            ->where('return_at', '>', Carbon::instance($from)->subMinutes($bufferMinutes));
    }

    /**
     * Spec I8 retention: expired holds that never became a booking go after a day. A hold whose license
     * photos are still waiting for the abandoned-upload purge stays until those are gone.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return $this->newQuery()->whereNull('reservation_id')->where('expires_at', '<', now()->subDay())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('license_images')->whereColumn('license_images.reservation_hold_id', 'reservation_holds.id'));
    }
}
