<?php

namespace App\Domain\Customers\Actions;

use App\Enums\StaffPermission;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/** Staff copy the renter's insurance card at the counter (or over the phone). The policy number is never logged. */
final class UpdateRenterInsurance
{
    public function run(Reservation $reservation, User $staff, string $provider, string $policy, string $expires): void
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not change bookings.');
        }
        $customer = $reservation->customer ?? throw ValidationException::withMessages(['insurance_company' => 'This booking has no renter.']);
        $provider = trim($provider);
        $policy = trim($policy);
        if (mb_strlen($provider) < 2 || mb_strlen($policy) < 4) {
            throw ValidationException::withMessages(['insurance_policy' => 'Enter the provider and the full policy number.']);
        }
        $date = CarbonImmutable::parse($expires);
        if ($date->endOfDay()->lt($reservation->return_at)) {
            throw ValidationException::withMessages(['insurance_expires' => 'The policy must be valid through the return date.']);
        }

        $customer->update(['insurance_company' => $provider, 'insurance_policy_number' => $policy, 'insurance_expires' => $date->toDateString()]);
        activity()->performedOn($reservation)->causedBy($staff)
            ->withProperties(['provider' => $provider, 'expires' => $date->toDateString()])
            ->log('Renter insurance updated');
    }
}
