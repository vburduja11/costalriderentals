<?php

namespace App\Domain\Deposits\Actions;

use App\Domain\Deposits\DepositRules;
use App\Domain\Payments\Gateway\IntentRequest;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Domain\Payments\SavedCard;
use App\Enums\DepositStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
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
 * Puts the security deposit hold on the card saved at booking (a manual-capture PaymentIntent,
 * confirmed off session). Nothing is taken: the money is only blocked until it is kept or released.
 */
final class PlaceDepositHold
{
    public function __construct(private PaymentGateway $gateway, private DepositRules $rules) {}

    /** @param  User|null  $staff  null when the system places it (rule 9 approved). */
    public function run(Reservation $reservation, ?User $staff = null, ?Deposit $replacing = null): Deposit
    {
        if ($staff !== null && ! $staff->can(StaffPermission::ManageDepositsAndRefunds->value)) {
            throw new AuthorizationException('You can not place deposit holds.');
        }
        if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true)) {
            throw ValidationException::withMessages(['deposit' => 'A deposit can only be held for a confirmed booking or a car that is out.']);
        }
        $active = $reservation->activeDeposit();
        if ($active !== null && $active->status->isOnCard() && $replacing?->id !== $active->id) {
            return $active; // Already on the card: never block the money twice.
        }
        $amount = $this->rules->amountFor($reservation);
        if ($amount === null) {
            $type = $reservation->vehicleClass->name ?? 'this vehicle type';
            throw ValidationException::withMessages(['deposit' => "There is no deposit amount for {$type} yet (Needs client approval, Fleet › Vehicle types)."]);
        }
        $card = SavedCard::forDeposit($reservation);
        $customerId = $reservation->customer?->stripe_customer_id;
        if ($card === null || $customerId === null) {
            throw ValidationException::withMessages(['deposit' => 'There is no saved card for the deposit on this booking. Use “Use another card for the deposit” so the renter enters one on the iPad.']);
        }

        $attempt = $reservation->deposits()->count() + 1;
        $key = "deposit-{$reservation->id}-{$attempt}";

        [$deposit, $payment] = DB::transaction(function () use ($reservation, $amount, $key, $staff, $card, $replacing, $active) {
            $payment = Payment::create([
                'reservation_id' => $reservation->id,
                'customer_id' => $reservation->customer_id,
                'purpose' => PaymentPurpose::DepositHold,
                'amount_cents' => $amount,
                'capture_method' => 'manual',
                'status' => PaymentStatus::RequiresConfirmation,
                'stripe_payment_method_id' => $card->stripe_payment_method_id,
                'card_brand' => $card->card_brand, 'card_last4' => $card->card_last4,
                'card_exp_month' => $card->card_exp_month, 'card_exp_year' => $card->card_exp_year, 'card_funding' => $card->card_funding,
                'idempotency_key' => $key,
                'created_by' => $staff?->id,
            ]);
            $deposit = $active?->status === DepositStatus::Scheduled ? $active : new Deposit(['reservation_id' => $reservation->id]);
            $deposit->fill([
                'payment_id' => $payment->id, 'amount_cents' => $amount, 'status' => DepositStatus::Scheduled,
                'replaces_deposit_id' => $replacing?->id,
            ])->save();

            return [$deposit, $payment];
        });

        try {
            $intent = $this->gateway->createIntent(new IntentRequest(
                amountCents: $amount,
                customerId: $customerId,
                idempotencyKey: $key,
                description: "Security deposit hold · #{$reservation->number}",
                metadata: ['reservation' => $reservation->number, 'purpose' => PaymentPurpose::DepositHold->value],
                saveCard: false,
                manualCapture: true,
                paymentMethodId: $card->stripe_payment_method_id,
            ));
        } catch (PaymentGatewayException $e) {
            $payment->update(['status' => PaymentStatus::RequiresPaymentMethod, 'failure_code' => self::failureCode($e), 'failure_message' => mb_substr($e->getMessage(), 0, 250)]);
            $deposit->update(['status' => DepositStatus::Failed, 'note' => self::reason($e)]);

            return $deposit->refresh();
        }

        $payment->update([
            'stripe_payment_intent_id' => $intent->id,
            'status' => $intent->status,
            'capture_before' => $intent->captureBefore,
            'extended_authorization' => $intent->captureBefore !== null && $intent->captureBefore->greaterThan(now()->addDays(8)),
            'failure_code' => $intent->failureCode,
            'failure_message' => $intent->failureMessage,
        ]);

        return app(SyncDeposit::class)->fromPayment($payment->refresh()) ?? $deposit->refresh();
    }

    /** Stripe's own words are for the log; this is what staff read. */
    public static function reason(\Throwable $e): string
    {
        $m = strtolower($e->getMessage());

        return match (true) {
            str_contains($m, 'may not be used again'), str_contains($m, 'without customer attachment') => 'The booking card was not saved for later use, so Stripe won’t hold the deposit on it.',
            str_contains($m, 'not eligible'), str_contains($m, 'not set up') => 'Stripe refused the hold because of the account setup, not the card.',
            default => 'The card declined the hold.',
        };
    }

    private static function failureCode(\Throwable $e): string
    {
        return self::reason($e) === 'The card declined the hold.' ? 'card_declined' : 'hold_not_possible';
    }
}
