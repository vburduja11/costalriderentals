<?php

namespace App\Observers;

use App\Domain\Delivery\Actions\SyncDeliveryJobs;
use App\Models\Reservation;

final class ReservationObserver
{
    public function saved(Reservation $reservation): void
    {
        if ($reservation->wasRecentlyCreated || $reservation->wasChanged(['status', 'pickup_at', 'return_at', 'pickup_address', 'return_address', 'checked_out_at', 'checked_in_at'])) {
            app(SyncDeliveryJobs::class)->run($reservation);
        }
    }
}
