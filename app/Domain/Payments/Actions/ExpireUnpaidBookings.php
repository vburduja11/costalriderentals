<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationHold;
use Illuminate\Support\Facades\DB;

/**
 * Frees the car when a booking was not paid within its window. Stripe is asked
 * first: a payment that is processing or paid is recorded, never cancelled under it.
 */
final class ExpireUnpaidBookings
{
    public const REASON = 'Not paid in time';

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly RecordPayment $record,
    ) {}

    /** @return int bookings cancelled */
    public function run(): int
    {
        $cancelled = 0;
        Reservation::query()->where('status', ReservationStatus::PendingPayment)
            ->where('payment_expires_at', '<', now())
            ->orderBy('id')->each(function (Reservation $reservation) use (&$cancelled) {
                if ($this->expire($reservation)) {
                    $cancelled++;
                }
            });

        return $cancelled;
    }

    /** Cancels one unpaid booking. False when Stripe says money is moving (it is recorded instead). */
    public function expire(Reservation $reservation, string $reason = self::REASON): bool
    {
        if (! $this->cancelOpenIntents($reservation)) {
            return false;
        }

        return DB::transaction(function () use ($reservation, $reason) {
            $locked = Reservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ReservationStatus::PendingPayment) {
                return false;
            }
            $locked->update(['status' => ReservationStatus::Cancelled, 'cancelled_at' => now(), 'cancellation_reason' => $reason, 'payment_expires_at' => null]);
            ReservationHold::where('reservation_id', $locked->id)->whereNull('released_at')->update(['released_at' => now()]);

            return true;
        });
    }

    /** Cancels every unpaid PaymentIntent of the booking. False when one of them has money moving. */
    public function cancelOpenIntents(Reservation $reservation): bool
    {
        foreach ($reservation->payments()->whereNotIn('status', [PaymentStatus::Succeeded->value, PaymentStatus::Canceled->value])->get() as $payment) {
            if (! $this->cancelIntent($payment)) {
                return false;
            }
        }

        return true;
    }

    private function cancelIntent(Payment $payment): bool
    {
        if ($payment->stripe_payment_intent_id === null) {
            $payment->update(['status' => PaymentStatus::Canceled]);

            return true;
        }

        try {
            $intent = $this->gateway->cancelIntent($payment->stripe_payment_intent_id);
        } catch (PaymentGatewayException) {
            $intent = $this->gateway->retrieveIntent($payment->stripe_payment_intent_id);
        }
        $this->record->fromIntent($intent);

        return $intent->status === PaymentStatus::Canceled;
    }
}
