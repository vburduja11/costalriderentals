<?php

namespace App\Domain\Booking\Actions;

use App\Models\ReservationHold;

/** The customer left checkout or changed the trip: give the car back. */
final class ReleaseHold
{
    public function run(ReservationHold $hold): void
    {
        if ($hold->released_at === null && $hold->reservation_id === null) {
            $hold->update(['released_at' => now()]);
        }
    }
}
