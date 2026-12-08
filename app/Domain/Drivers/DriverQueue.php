<?php

namespace App\Domain\Drivers;

use App\Domain\Settings\Policy;
use App\Enums\DriverApprovalStatus;
use App\Enums\ReservationStatus;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Drivers staff still have to check: on a paid, upcoming or current booking, not yet approved. */
final class DriverQueue
{
    public const ACTIVE = [ReservationStatus::Confirmed, ReservationStatus::CheckedOut];

    public const OPEN = [DriverApprovalStatus::Pending, DriverApprovalStatus::NeedsNewPhoto];

    public function __construct(private readonly Policy $policy) {}

    /** @return Builder<Driver> */
    public function drivers(): Builder
    {
        return Driver::query()->whereIn('approval_status', self::OPEN)
            ->whereHas('reservations', fn (Builder $q) => $q->whereIn('status', self::ACTIVE));
    }

    /**
     * Customers whose booking has at least one driver waiting.
     *
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public static function scopeCustomers(Builder $query): Builder
    {
        return $query->whereHas('reservations', fn (Builder $r) => $r->whereIn('status', self::ACTIVE)
            ->whereHas('drivers', fn (Builder $d) => $d->whereIn('approval_status', self::OPEN)));
    }

    /** The earliest pickup among bookings with a driver waiting. */
    public function nextWaitingPickup(): ?Reservation
    {
        return Reservation::with(['customer', 'drivers'])->whereIn('status', self::ACTIVE)
            ->whereHas('drivers', fn (Builder $d) => $d->whereIn('approval_status', self::OPEN))
            ->orderBy('pickup_at')->first();
    }

    /** Policy 6: drivers must be approved this long before pickup. Null until the owner decides. */
    public function deadline(Reservation $reservation): ?CarbonImmutable
    {
        $hours = $this->policy->value('drivers.approval_deadline_hours');

        return is_numeric($hours) ? CarbonImmutable::instance($reservation->pickup_at)->subHours((int) $hours) : null;
    }
}
