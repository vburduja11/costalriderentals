<?php

namespace App\Domain\Payments;

use App\Enums\PaymentPurpose;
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
            ->where('card_saved', true) // Stripe refuses to reuse a card the payment didn't save
            ->whereNotNull('stripe_payment_method_id')
            ->latest('id')
            ->first();
    }

    /** The card for a deposit hold: one the renter entered for the deposit at pickup, else the booking card. */
    public static function forDeposit(Reservation $reservation): ?Payment
    {
        return $reservation->payments()
            ->where('purpose', PaymentPurpose::DepositHold)->where('is_deposit_card', true)
            ->whereNotNull('stripe_payment_method_id')
            ->whereHas('deposit', fn ($d) => $d->whereNotNull('held_at'))
            ->latest('id')->first() ?? self::for($reservation);
    }

    /** A deposit card the renter has not finished entering on the iPad yet. */
    public static function pendingDepositCard(Reservation $reservation): ?Payment
    {
        return $reservation->payments()
            ->where('purpose', PaymentPurpose::DepositHold)->where('is_deposit_card', true)
            ->whereIn('status', [PaymentStatus::RequiresPaymentMethod, PaymentStatus::RequiresConfirmation, PaymentStatus::RequiresAction])
            ->whereNull('failure_code')
            ->latest('id')->first();
    }
}
