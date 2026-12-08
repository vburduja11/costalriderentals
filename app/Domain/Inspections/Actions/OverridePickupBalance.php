<?php

namespace App\Domain\Inspections\Actions;

use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Owner only: let the pickup start while money is still owed. Records who, when, how much and
 * why on the booking and in its activity log. Covers that amount only: if the balance grows,
 * the pickup is blocked again.
 */
final class OverridePickupBalance
{
    public function run(Reservation $reservation, User $owner, string $reason): void
    {
        if (! $owner->hasRole(StaffRole::Owner->value)) {
            throw new AuthorizationException('Only the owner can start a pickup with money owed.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Give a reason for letting the car go out unpaid.']);
        }
        if ($reservation->balance_cents <= 0) {
            throw ValidationException::withMessages(['reason' => 'Nothing is owed on this booking.']);
        }

        $reservation->forceFill([
            'pickup_override_by' => $owner->id, 'pickup_override_at' => now(),
            'pickup_override_owed_cents' => $reservation->balance_cents, 'pickup_override_reason' => mb_substr($reason, 0, 500),
        ])->save();

        activity()->performedOn($reservation)->causedBy($owner)
            ->withProperties(['owed_cents' => $reservation->balance_cents, 'reason' => $reason])
            ->log('Pickup started with a balance owed');
    }
}
