<?php

namespace App\Domain\Payments;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Reservation;

/** The card the renter saved when booking (setup_future_usage), for the deposit and agreed charges. */
final class SavedCard
{
    public static function for(Reservation $reservation): ?Payment
    {
        return $reservation->payments()
            ->where('status', PaymentStatus::Succeeded)
            ->whereNotNull('stripe_payment_method_id')
            ->latest('id')
            ->first();
    }
}
