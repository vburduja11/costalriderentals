<?php

namespace App\Domain\Fleet\Actions;

use App\Enums\StaffPermission;
use App\Enums\VehicleStatus;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Takes a car off the road: status "In the shop" plus an open-ended block. */
final class SendVehicleToShop
{
    public function run(User $by, Vehicle $vehicle, string $reason): void
    {
        if (! $by->can(StaffPermission::ManageFleet->value)) {
            throw new AuthorizationException('You cannot change the fleet.');
        }

        DB::transaction(function () use ($by, $vehicle, $reason) {
            $vehicle->update(['status' => VehicleStatus::Maintenance]);
            $vehicle->blocks()->create(['starts_at' => now(), 'ends_at' => null, 'reason' => $reason, 'created_by' => $by->id]);
        });
    }
}
