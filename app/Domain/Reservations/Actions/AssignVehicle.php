<?php

namespace App\Domain\Reservations\Actions;

use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\TripWindow;
use App\Enums\InspectionStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Assign car" on the workspace and drag-to-move on the calendar: picks the actual car for a
 * booking. Only a car of the booked class that is free for the whole trip (turnaround included).
 */
final class AssignVehicle
{
    public function __construct(private readonly AvailabilityService $availability) {}

    public function run(Reservation $reservation, Vehicle $vehicle, User $staff): Reservation
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not assign cars.');
        }
        $fail = fn (string $m) => throw ValidationException::withMessages(['vehicle' => $m]);

        return DB::transaction(function () use ($reservation, $vehicle, $fail) {
            $reservation = Reservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if (! in_array($reservation->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true)) {
                $fail('The car can only be changed before it goes out.');
            }
            if ($vehicle->vehicle_class_id !== $reservation->vehicle_class_id) {
                $fail("{$vehicle->title()} is not a {$reservation->vehicleClass->name}. Change the booking's car class first.");
            }
            Vehicle::whereKey($vehicle->id)->lockForUpdate()->first();
            if (! $this->availability->isCarFree($vehicle, $this->window($reservation), $reservation->id)) {
                $fail("{$vehicle->title()} is not free for these dates.");
            }

            $reservation->update(['vehicle_id' => $vehicle->id]);
            $reservation->inspections()->where('status', InspectionStatus::ToDo)->update(['vehicle_id' => $vehicle->id]);

            return $reservation;
        });
    }

    /**
     * Cars of the booked class that are free for this trip, for the pick list.
     *
     * @return Collection<int, Vehicle>
     */
    public function freeCars(Reservation $reservation): Collection
    {
        $window = $this->window($reservation);

        return Vehicle::where('vehicle_class_id', $reservation->vehicle_class_id)->orderBy('unit_number')->get()
            ->filter(fn (Vehicle $v) => $v->id === $reservation->vehicle_id || $this->availability->isCarFree($v, $window, $reservation->id))
            ->values();
    }

    private function window(Reservation $reservation): TripWindow
    {
        return TripWindow::fromLocal($reservation->pickup_at, $reservation->return_at);
    }
}
