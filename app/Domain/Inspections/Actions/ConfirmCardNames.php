<?php

namespace App\Domain\Inspections\Actions;

use App\Enums\StaffPermission;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/** Staff ticked "Every card is in the renter's or a listed driver's name" (checked by hand against the cards). */
final class ConfirmCardNames
{
    public function run(Reservation $reservation, User $staff): void
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not start pickups.');
        }
        $cards = $reservation->cardsUsed();
        $reservation->forceFill(['cards_confirmed_by' => $staff->id, 'cards_confirmed_at' => now(), 'cards_confirmed_count' => count($cards)])->save();

        activity()->performedOn($reservation)->causedBy($staff)->withProperties(['cards' => $cards])->log('Card names checked');
    }
}
