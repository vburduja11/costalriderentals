<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Deposits\DepositRules;
use App\Domain\Payments\Gateway\IntentData;
use App\Domain\Payments\Gateway\IntentRequest;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Domain\Payments\PaymentSession;
use App\Domain\Payments\SavedCard;
use App\Enums\DepositStatus;
use App\Enums\PaymentPurpose;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Models\Deposit;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Use another card for the deposit" at pickup: a manual-capture PaymentIntent for the deposit amount
 * that the renter confirms on the counter iPad (Stripe Payment Element). Once Stripe holds it, it
 * becomes the deposit and any hold on the booking card is released (SyncDeposit). The card is saved
 * for this booking so a long rental can renew the hold on it. Keep, release and refund work as usual.
 */
final class StartDepositCard
{
    public function __construct(private PaymentGateway $gateway, private DepositRules $rules) {}

    public function run(Reservation $reservation, User $staff): PaymentSession
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not start pickups.');
        }
        if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true)) {
            throw ValidationException::withMessages(['deposit' => 'A deposit card can only be added to a confirmed booking or a car that is out.']);
        }
        $amount = $this->rules->amountFor($reservation)
            ?? throw ValidationException::withMessages(['deposit' => 'There is no deposit amount for this vehicle type yet (Fleet › Vehicle types).']);
        $customer = $reservation->customer ?? throw ValidationException::withMessages(['deposit' => 'This booking has no renter.']);
        if ($customer->stripe_customer_id === null) {
            $customer->update(['stripe_customer_id' => $this->stripe(fn () => $this->gateway->customer(null, $customer->email, $customer->fullName(), $customer->phone, "customer:{$customer->id}"))]);
        }

        // Started already and not finished: show the same form again rather than a second hold.
        $open = SavedCard::pendingDepositCard($reservation);
        if ($open?->stripe_payment_intent_id !== null && $open->amount_cents === $amount) {
            return new PaymentSession($open, (string) $this->stripe(fn () => $this->gateway->retrieveIntent((string) $open->stripe_payment_intent_id))->clientSecret);
        }

        $active = $reservation->activeDeposit();
        $attempt = $reservation->deposits()->count() + 1;
        $key = "deposit-card-{$reservation->id}-{$attempt}";

        // Stripe first: if it fails nothing is saved, and the deposit stays as it was.
        // A retry uses the same key, so Stripe hands back the same PaymentIntent.
        /** @var IntentData $intent */
        $intent = $this->stripe(fn () => $this->gateway->createIntent(new IntentRequest(
            amountCents: $amount,
            customerId: (string) $customer->stripe_customer_id,
            idempotencyKey: $key,
            description: "Security deposit hold (card at pickup) · #{$reservation->number}",
            metadata: ['reservation' => $reservation->number, 'purpose' => PaymentPurpose::DepositHold->value, 'environment' => (string) app()->environment()],
            saveCard: true,
            manualCapture: true,
        )));

        [$payment, $deposit] = DB::transaction(function () use ($reservation, $customer, $amount, $key, $staff, $active, $intent) {
            $payment = Payment::create([
                'reservation_id' => $reservation->id, 'customer_id' => $customer->id, 'purpose' => PaymentPurpose::DepositHold,
                'amount_cents' => $amount, 'capture_method' => 'manual', 'is_deposit_card' => true, 'card_saved' => true,
                'status' => $intent->status, 'stripe_payment_intent_id' => $intent->id, 'idempotency_key' => $key, 'created_by' => $staff->id,
            ]);
            $deposit = Deposit::create([
                'reservation_id' => $reservation->id, 'payment_id' => $payment->id, 'amount_cents' => $amount, 'status' => DepositStatus::Scheduled,
                'replaces_deposit_id' => $active?->status->isOnCard() ? $active->id : null,
            ]);
            // A scheduled hold on the booking card that never went on is dropped.
            if ($active?->status === DepositStatus::Scheduled) {
                $active->update(['status' => DepositStatus::Failed, 'note' => 'Replaced by a card entered at pickup.']);
            }

            return [$payment, $deposit];
        });

        activity()->performedOn($reservation)->causedBy($staff)->withProperties(['deposit' => $deposit->id, 'cents' => $amount])
            ->log('Deposit card started on the iPad');

        return new PaymentSession($payment->refresh(), (string) $intent->clientSecret);
    }

    /**
     * A Stripe error becomes a message for staff, not an error page.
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
            throw ValidationException::withMessages(['deposit' => 'Stripe could not open the card form: '.rtrim($e->getMessage(), '.').'. Try again in a minute.']);
        }
    }
}
