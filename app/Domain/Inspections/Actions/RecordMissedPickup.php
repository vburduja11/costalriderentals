<?php

namespace App\Domain\Inspections\Actions;

use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A car went out without the iPad pickup inspection (paper form, or older data). Before the return can
 * be checked, staff type the mileage and fuel it left with, from the paper form or the last known
 * reading, so extra miles and refuel are worked out as usual. There are no pickup photos to compare
 * with; the record says so in the activity log.
 */
final class RecordMissedPickup
{
    public function run(Reservation $reservation, User $staff, mixed $odometer, mixed $fuelEighths): Inspection
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not change bookings.');
        }
        if ($reservation->status !== ReservationStatus::CheckedOut) {
            throw ValidationException::withMessages(['odometer' => 'Only a car that is out can have its pickup reading added.']);
        }
        $miles = filter_var($odometer, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2_000_000]]);
        $fuel = filter_var($fuelEighths, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 8]]);
        if ($miles === false || $fuel === false) {
            throw ValidationException::withMessages(['odometer' => 'Enter the miles and the fuel level when the car went out.']);
        }

        return DB::transaction(function () use ($reservation, $staff, $miles, $fuel) {
            $existing = $reservation->inspection(InspectionType::Pickup);
            if ($existing?->isCompleted()) {
                throw ValidationException::withMessages(['odometer' => 'The pickup inspection is already finished.']);
            }
            $values = [
                'vehicle_id' => $reservation->vehicle_id, 'status' => InspectionStatus::Completed,
                'odometer' => $miles, 'fuel_eighths' => $fuel, 'performed_by' => $staff->id,
                'started_at' => $reservation->checked_out_at ?? now(), 'completed_at' => $reservation->checked_out_at ?? now(),
            ];
            $pickup = $existing ?? new Inspection(['reservation_id' => $reservation->id, 'type' => InspectionType::Pickup]);
            $pickup->fill($values)->save();

            activity()->performedOn($reservation)->causedBy($staff)
                ->withProperties(['odometer' => $miles, 'fuel_eighths' => $fuel])
                ->log('Pickup mileage and fuel added after the car went out (no pickup inspection)');

            return $pickup;
        });
    }
}
