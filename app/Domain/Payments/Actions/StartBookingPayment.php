<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Booking\Actions\CreateReservationFromHold;
use App\Domain\Booking\HoldExpired;
use App\Domain\Payments\Gateway\IntentRequest;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\PaymentPlans;
use App\Domain\Payments\PaymentSession;
use App\Domain\Settings\Policy;
use App\Enums\PaymentPlan;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationHold;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Step 5 "Pay": the hold becomes a booking waiting for payment (so the car stays
 * ours), then a PaymentIntent is opened for the amount due now (spec I6 money flow 1).
 * Safe to call again: a retry or a change of plan reuses the same booking and intent.
 */
final class StartBookingPayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentPlans $plans,
        private readonly Policy $policy,
        private readonly CreateReservationFromHold $creator,
    ) {}

    public function run(ReservationHold $hold, PaymentPlan $plan, bool $smsOptIn = false): PaymentSession
    {
        if (! $this->plans->isOffered($plan)) {
            throw new LogicException('That payment option is not offered.');
        }

        $reservation = $this->reservationFor($hold, $plan, $smsOptIn);
        $customer = $reservation->customer;
        if ($customer === null) {
            throw new LogicException('The booking has no customer.');
        }

        if ($customer->stripe_customer_id === null) {
            $customer->update(['stripe_customer_id' => $this->gateway->customer(
                null, $customer->email, $customer->fullName(), $customer->phone, "cust:{$customer->id}",
            )]);
        }

        $due = $this->plans->dueNowCents($plan, $reservation->total_cents);

        return $this->intentFor($reservation, $customer, $due);
    }

    private function reservationFor(ReservationHold $hold, PaymentPlan $plan, bool $smsOptIn): Reservation
    {
        $minutes = (int) $this->policy->value('system.checkout_hold_minutes');

        return DB::transaction(function () use ($hold, $plan, $smsOptIn, $minutes) {
            $hold = ReservationHold::whereKey($hold->id)->lockForUpdate()->firstOrFail();

            if ($hold->reservation_id !== null) {
                $reservation = Reservation::whereKey($hold->reservation_id)->lockForUpdate()->firstOrFail();
                if ($reservation->status !== ReservationStatus::PendingPayment) {
                    throw new HoldExpired('This booking can no longer be paid here.');
                }
                $reservation->update(['payment_plan' => $plan, 'payment_expires_at' => now()->addMinutes(max(1, $minutes)), 'sms_opt_in' => $smsOptIn]);

                return $reservation;
            }

            return $this->creator->create($hold, $plan, $smsOptIn, ReservationSource::Web, null, now()->addMinutes(max(1, $minutes)));
        });
    }

    private function intentFor(Reservation $reservation, Customer $customer, int $due): PaymentSession
    {
        $open = $reservation->payments()->where('purpose', PaymentPurpose::Booking)
            ->whereNotIn('status', [PaymentStatus::Succeeded, PaymentStatus::Canceled])->latest('id')->first();

        if ($open?->stripe_payment_intent_id !== null) {
            $intent = $this->gateway->retrieveIntent($open->stripe_payment_intent_id);
            if ($intent->status->isInFlight()) {
                throw new LogicException('This payment is already being processed.');
            }
            if ($intent->amountCents !== $due) {
                $intent = $this->gateway->updateAmount($intent->id, $due);
                $open->update(['amount_cents' => $due]);
            }

            return new PaymentSession($open, (string) $intent->clientSecret);
        }

        $attempt = $reservation->payments()->where('purpose', PaymentPurpose::Booking)->count() + 1;
        $payment = $open ?? Payment::create([
            'reservation_id' => $reservation->id,
            'customer_id' => $customer->id,
            'purpose' => PaymentPurpose::Booking,
            'amount_cents' => $due,
            'idempotency_key' => "res:{$reservation->id}:booking:{$attempt}",
        ]);

        $intent = $this->gateway->createIntent(new IntentRequest(
            amountCents: $due,
            customerId: (string) $customer->stripe_customer_id,
            idempotencyKey: $payment->idempotency_key,
            description: "Coastal Ride booking {$reservation->number}",
            metadata: ['reservation' => $reservation->number, 'purpose' => PaymentPurpose::Booking->value, 'environment' => (string) app()->environment()],
            receiptEmail: null,
        ));
        $payment->update(['stripe_payment_intent_id' => $intent->id, 'status' => $intent->status, 'amount_cents' => $intent->amountCents]);

        return new PaymentSession($payment, (string) $intent->clientSecret);
    }
}
