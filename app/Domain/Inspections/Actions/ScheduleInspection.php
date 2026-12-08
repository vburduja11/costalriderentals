<?php

namespace App\Domain\Inspections\Actions;

use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Models\Inspection;
use App\Models\Reservation;

/** Puts a "to do" inspection on the list: pickup when a booking is paid, return when the car goes out. */
final class ScheduleInspection
{
    public function run(Reservation $reservation, InspectionType $type): Inspection
    {
        return Inspection::query()->firstOrCreate(
            ['reservation_id' => $reservation->id, 'type' => $type],
            ['vehicle_id' => $reservation->vehicle_id, 'status' => InspectionStatus::ToDo, 'current_step' => 1],
        );
    }
}
