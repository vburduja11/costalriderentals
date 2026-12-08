<?php

namespace App\Models;

use Database\Factories\ReservationHoldFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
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
 * @property array<int, int>|null $addons addon id => quantity
 * @property Carbon $expires_at
 * @property int|null $reservation_id
 * @property Carbon|null $released_at
 */
class ReservationHold extends Model
{
    /** @use HasFactory<ReservationHoldFactory> */
    use HasFactory, HasUlids;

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
        ];
    }

    /** @return BelongsTo<VehicleClass, $this> */
    public function vehicleClass(): BelongsTo
    {
        return $this->belongsTo(VehicleClass::class);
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
}
