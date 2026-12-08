<?php

namespace App\Domain\Booking;

use App\Domain\Settings\Policy;
use App\Enums\AddonUnitStatus;
use App\Enums\VehicleStatus;
use App\Models\Addon;
use App\Models\Reservation;
use App\Models\ReservationAddon;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who is free for a trip (spec I2): rentable cars, minus blocks, bookings and
 * live checkout holds, with the turnaround buffer after each rental (Policy 22).
 * Booking code calls this inside a transaction that has locked the class row.
 */
final class AvailabilityService
{
    public function __construct(private readonly Policy $policy) {}

    /** $ignoreReservationId leaves out the booking itself when its renter changes the dates. */
    public function freeCars(VehicleClass $class, TripWindow $window, ?int $ignoreReservationId = null): int
    {
        $buffer = $this->bufferMinutes();

        $rentable = $this->rentableCars($window)->where('vehicle_class_id', $class->id)->count();

        $booked = Reservation::where('vehicle_class_id', $class->id)
            ->when($ignoreReservationId, fn (Builder $query) => $query->whereKeyNot($ignoreReservationId))
            ->overlapping($window->pickupAt, $window->returnAt, $buffer)->count();

        $held = ReservationHold::live()->where('vehicle_class_id', $class->id)
            ->overlapping($window->pickupAt, $window->returnAt, $buffer)->count();

        return max(0, $rentable - $booked - $held);
    }

    /** For staff assigning a specific car. */
    public function isCarFree(Vehicle $car, TripWindow $window, ?int $ignoreReservationId = null): bool
    {
        $buffer = $this->bufferMinutes();

        return $this->rentableCars($window)->whereKey($car->id)->exists()
            && ! Reservation::where('vehicle_id', $car->id)
                ->when($ignoreReservationId, fn (Builder $query) => $query->whereKeyNot($ignoreReservationId))
                ->overlapping($window->pickupAt, $window->returnAt, $buffer)->exists()
            && ! ReservationHold::live()->where('vehicle_id', $car->id)
                ->overlapping($window->pickupAt, $window->returnAt, $buffer)->exists();
    }

    /**
     * Units of an extra free for the whole trip; null when it has no stock to count.
     * $ignoreHold leaves out the customer's own hold when they change their extras.
     */
    public function freeUnits(Addon $addon, TripWindow $window, ?ReservationHold $ignoreHold = null, ?int $ignoreReservationId = null): ?int
    {
        if (! $addon->tracks_units) {
            return null;
        }

        $buffer = $this->bufferMinutes();

        $units = $addon->units()
            ->where('status', AddonUnitStatus::Available)
            ->where(fn (Builder $query) => $query->whereNull('expires_on')->orWhereDate('expires_on', '>=', $window->returnAt->toDateString()))
            ->count();

        $booked = (int) ReservationAddon::where('addon_id', $addon->id)
            ->when($ignoreReservationId, fn (Builder $query) => $query->where('reservation_id', '!=', $ignoreReservationId))
            ->whereHas('reservation', fn (Builder $query) => $query->overlapping($window->pickupAt, $window->returnAt, $buffer))
            ->sum('quantity');

        $held = ReservationHold::live()->overlapping($window->pickupAt, $window->returnAt, $buffer)
            ->when($ignoreHold, fn (Builder $query) => $query->whereKeyNot($ignoreHold?->id))
            ->whereNotNull('addons')->get()
            ->sum(fn (ReservationHold $hold) => (int) ($hold->addons[$addon->id] ?? 0));

        return max(0, $units - $booked - $held);
    }

    /** @return Builder<Vehicle> cars that can go out and have no block during the trip */
    private function rentableCars(TripWindow $window): Builder
    {
        return Vehicle::query()
            ->whereNotIn('status', [VehicleStatus::OutOfService, VehicleStatus::Retired])
            ->whereDoesntHave('blocks', fn (Builder $query) => $query
                ->where('starts_at', '<', $window->returnAt)
                ->where(fn (Builder $q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $window->pickupAt)));
    }

    private function bufferMinutes(): int
    {
        $value = $this->policy->value('trip.turnaround_buffer_minutes');

        return is_numeric($value) ? (int) $value : 0;
    }
}
