<?php

namespace App\Domain\Fleet\Actions;

use App\Enums\StaffPermission;
use App\Enums\VehicleStatus;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Back on the road: status "Ready to rent" and the open shop block closes now. */
final class ReturnVehicleFromShop
{
    public function run(User $by, Vehicle $vehicle): void
    {
        if (! $by->can(StaffPermission::ManageFleet->value)) {
            throw new AuthorizationException('You cannot change the fleet.');
        }

        DB::transaction(function () use ($vehicle) {
            $vehicle->update(['status' => VehicleStatus::Available]);
            $vehicle->blocks()->whereNull('ends_at')->update(['ends_at' => now()]);
        });
    }
}
