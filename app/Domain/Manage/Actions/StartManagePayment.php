<?php

namespace App\Domain\Manage\Actions;

use App\Domain\Payments\Gateway\IntentRequest;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Domain\Payments\PaymentSession;
use App\Enums\BookingChangeStatus;
use App\Enums\BookingChangeType;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\BookingChange;
use App\Models\Payment;
use App\Models\Reservation;
use App\Support\Money;
use Illuminate\Validation\ValidationException;

/** A PaymentIntent for the Payment Element in Manage My Booking: the balance, or a change that costs more. */
final class StartManagePayment
{
    public function __construct(private PaymentGateway $gateway) {}

    /**
     * The whole balance, or part of it ($1 up to what is owed) so the renter can split it across
     * several cards: each card is its own PaymentIntent, and the booking is paid when the balance is $0.
     */
    public function forBalance(Reservation $reservation, ?int $cents = null): PaymentSession
    {
        $balance = $reservation->balance_cents;
        if ($balance <= 0) {
            throw ValidationException::withMessages(['payment' => 'Nothing is owed on this booking.']);
        }
        $cents ??= $balance;
        if ($cents < min(100, $balance)) {
            throw ValidationException::withMessages(['payment' => 'Pay at least $1.00.']);
        }
        if ($cents > $balance) {
            throw ValidationException::withMessages(['payment' => 'Pay at most '.Money::format($balance).' (the balance due).']);
        }

        return $this->session($reservation, PaymentPurpose::Balance, $cents,
            ($cents === $balance ? 'Balance' : 'Part of the balance')." · {$reservation->number}", "balance:{$balance}:{$cents}");
    }

    public function forChange(BookingChange $change): PaymentSession
    {
        if ($change->status !== BookingChangeStatus::AwaitingPayment || $change->difference_cents <= 0) {
            throw ValidationException::withMessages(['payment' => 'This change has nothing to pay.']);
        }
        $purpose = in_array($change->type, [BookingChangeType::Dates, BookingChangeType::Extend], true) ? PaymentPurpose::Extension : PaymentPurpose::AdditionalCharges;
        $session = $this->session($change->reservation, $purpose, $change->difference_cents, "{$change->type->label()} · {$change->reservation->number}", "change:{$change->id}");
        $change->update(['payment_id' => $session->payment->id]);

        return $session;
    }

    private function session(Reservation $reservation, PaymentPurpose $purpose, int $amount, string $description, ?string $key = null): PaymentSession
    {
        $customer = $reservation->customer ?? throw ValidationException::withMessages(['payment' => 'This booking has no renter.']);
        if ($customer->stripe_customer_id === null) {
            $customer->update(['stripe_customer_id' => $this->stripe(fn () => $this->gateway->customer(null, $customer->email, $customer->fullName(), $customer->phone, "customer:{$customer->id}"))]);
        }
        $key ??= "balance:{$reservation->balance_cents}";

        // Reuse an unpaid intent for the same thing, so reloading the page never charges twice.
        $open = $reservation->payments()->where('purpose', $purpose)->where('amount_cents', $amount)
            ->where('idempotency_key', 'like', "res:{$reservation->id}:{$key}:%")
            ->whereIn('status', [PaymentStatus::RequiresPaymentMethod, PaymentStatus::RequiresConfirmation, PaymentStatus::RequiresAction])
            ->latest('id')->first();
        if ($open?->stripe_payment_intent_id !== null) {
            $intent = $this->stripe(fn () => $this->gateway->retrieveIntent((string) $open->stripe_payment_intent_id));
            if (! $intent->status->isInFlight()) {
                return new PaymentSession($open, (string) $intent->clientSecret);
            }
        }

        $attempt = $reservation->payments()->count() + 1;
        $idempotencyKey = "res:{$reservation->id}:{$key}:{$attempt}";
        // Stripe first: if it fails, nothing is saved and the renter can simply try again.
        $intent = $this->stripe(fn () => $this->gateway->createIntent(new IntentRequest(
            amountCents: $amount,
            customerId: (string) $customer->stripe_customer_id,
            idempotencyKey: $idempotencyKey,
            description: $description,
            metadata: ['reservation' => $reservation->number, 'purpose' => $purpose->value, 'environment' => (string) app()->environment()],
            // Saved to the renter's Stripe customer, so the same card can carry the deposit hold at pickup.
            saveCard: true,
        )));
        $payment = Payment::create([
            'reservation_id' => $reservation->id, 'customer_id' => $customer->id, 'purpose' => $purpose,
            'amount_cents' => $amount, 'idempotency_key' => $idempotencyKey, 'card_saved' => true,
            'stripe_payment_intent_id' => $intent->id, 'status' => $intent->status,
        ]);

        return new PaymentSession($payment, (string) $intent->clientSecret);
    }

    /**
     * A Stripe error becomes a plain message for the renter, not an error page. The details go to the log.
     *
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function stripe(callable $call): mixed
    {
        try {
            return $call();
        } catch (PaymentGatewayException $e) {
            report($e);
            throw ValidationException::withMessages(['payment' => 'We could not start the payment just now. Please try again in a minute, or call us.']);
        }
    }
}
