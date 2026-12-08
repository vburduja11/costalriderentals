<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\TripWindow;
use App\Domain\Deposits\Actions\PlaceDepositHold;
use App\Domain\Deposits\Actions\SyncDeposit;
use App\Domain\Deposits\DepositRules;
use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Domain\Manage\Actions\ChangeBooking;
use App\Domain\Operations\StaffAlerts;
use App\Domain\Payments\Gateway\IntentData;
use App\Domain\Refunds\Actions\RequestRefund;
use App\Enums\InspectionType;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Mail\BookingConfirmed;
use App\Mail\PaymentReceipt;
use App\Models\BookingChange;
use App\Models\NumberSequence;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationHold;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Copies Stripe's server-side PaymentIntent state onto our payment, and confirms
 * the booking when it succeeds (spec I6: never trust the browser alone). Called by
 * the webhook job and by the return page, whichever comes first; safe to repeat.
 */
final class RecordPayment
{
    public function __construct(private readonly AvailabilityService $availability) {}

    public function fromIntent(IntentData $intent): ?Payment
    {
        $confirmed = false;
        $justPaid = false;

        $payment = DB::transaction(function () use ($intent, &$confirmed, &$justPaid) {
            $payment = Payment::where('stripe_payment_intent_id', $intent->id)->lockForUpdate()->first();
            if ($payment === null) {
                Log::warning('Stripe intent with no payment row', ['intent' => $intent->id]);

                return null;
            }

            $payment->fill([
                'status' => $intent->status,
                'stripe_payment_method_id' => $intent->paymentMethodId ?? $payment->stripe_payment_method_id,
                'stripe_charge_id' => $intent->chargeId ?? $payment->stripe_charge_id,
                'card_brand' => $intent->cardBrand ?? $payment->card_brand,
                'card_last4' => $intent->cardLast4 ?? $payment->card_last4,
                'card_exp_month' => $intent->cardExpMonth ?? $payment->card_exp_month,
                'card_exp_year' => $intent->cardExpYear ?? $payment->card_exp_year,
                'card_funding' => $intent->cardFunding ?? $payment->card_funding,
                'failure_code' => $intent->failureCode,
                'failure_message' => $intent->failureMessage,
                'capture_before' => $intent->captureBefore,
            ]);

            // Deposit holds settle through SettleDeposit (keep / release), never as a booking payment.
            if ($payment->purpose === PaymentPurpose::DepositHold) {
                $payment->save();

                return $payment;
            }

            if ($intent->status === PaymentStatus::Succeeded && $payment->paid_at === null) {
                $payment->fill([
                    'paid_at' => now(),
                    'captured_cents' => $intent->amountReceivedCents ?: $intent->amountCents,
                    'receipt_number' => sprintf('INV-%d-%04d', now()->year, NumberSequence::take('invoice', now()->year, 1)),
                ]);
                $payment->save();
                $this->applyChange($payment);
                $confirmed = $this->applyToReservation($payment);
                $justPaid = true;

                return $payment;
            }

            $payment->save();

            return $payment;
        });

        if ($payment?->purpose === PaymentPurpose::DepositHold) {
            app(SyncDeposit::class)->fromPayment($payment);

            return $payment;
        }

        if ($confirmed && $payment !== null && app(DepositRules::class)->placeAutomatically('at_booking')) {
            try {
                app(PlaceDepositHold::class)->run($payment->reservation->refresh());
            } catch (ValidationException $e) {
                Log::warning('Deposit hold not placed at booking', ['reservation' => $payment->reservation->number, 'why' => $e->getMessage()]);
            }
        }

        if ($payment !== null && $payment->status === PaymentStatus::RequiresPaymentMethod && $payment->failure_message !== null) {
            app(StaffAlerts::class)->paymentFailed($payment);
        }

        if ($justPaid && ! $confirmed && $payment !== null && $payment->reservation->customer !== null) {
            Mail::to($payment->reservation->customer->email)->queue(new PaymentReceipt($payment->id));
        }

        if ($confirmed && $payment !== null) {
            $reservation = $payment->reservation;
            if ($reservation->source === ReservationSource::Web) {
                app(StaffAlerts::class)->newOnlineBooking($reservation);
            }
            if ($reservation->customer !== null) {
                Mail::to($reservation->customer->email)->queue(new BookingConfirmed($reservation->id, $payment->id));
            }
        }

        return $payment;
    }

    /** A Manage My Booking change waiting for this payment: make it now, or refund if the car was taken meanwhile. */
    private function applyChange(Payment $payment): void
    {
        $change = BookingChange::where('payment_id', $payment->id)->first();
        if ($change === null || app(ChangeBooking::class)->apply($change)) {
            return;
        }
        DB::afterCommit(fn () => app(RequestRefund::class)->run($payment->reservation->refresh(), $payment->captured_cents, RefundReason::BookingChanged,
            "{$change->type->label()} could not be made: ".($change->refresh()->note ?? 'no longer available').'.'));
    }

    /** True when this payment confirmed the booking (and the confirmation email should go). */
    private function applyToReservation(Payment $payment): bool
    {
        $reservation = Reservation::whereKey($payment->reservation_id)->lockForUpdate()->firstOrFail();
        $paid = $reservation->paid_cents + $payment->captured_cents;
        $reservation->fill(['paid_cents' => $paid, 'balance_cents' => max(0, $reservation->total_cents - $paid + $reservation->refunded_cents)]);

        // Two cards paid parts of the balance at the same moment and together paid too much:
        // the reservation row is locked, so only the payment that went over is refunded, once.
        $over = $paid - $reservation->refunded_cents - $reservation->total_cents
            - (int) $reservation->refunds()->where('status', 'pending')->sum('amount_cents');
        if ($payment->purpose === PaymentPurpose::Balance && $over > 0 && $reservation->status !== ReservationStatus::PendingPayment) {
            $amount = min($over, $payment->captured_cents);
            DB::afterCommit(fn () => app(RequestRefund::class)->runOn($payment->refresh(), $amount, RefundReason::Overcharge,
                'Paid more than the balance: two card payments went through at once.'));
            Log::warning('Balance overpaid, refunding the difference', ['reservation' => $reservation->number, 'cents' => $amount]);
        }

        $confirm = $reservation->status === ReservationStatus::PendingPayment;

        // Paid after the payment window closed: take it back only if the car is still free.
        if ($reservation->status === ReservationStatus::Cancelled && $reservation->cancellation_reason === ExpireUnpaidBookings::REASON) {
            $window = TripWindow::fromLocal($reservation->pickup_at, $reservation->return_at);
            if ($this->availability->freeCars($reservation->vehicleClass, $window) > 0) {
                $confirm = true;
                $reservation->fill(['cancelled_at' => null, 'cancellation_reason' => null]);
            } else {
                $reservation->internal_notes = trim(($reservation->internal_notes ?? '')."\nPaid {$payment->receipt_number} after the payment window closed and the car was no longer free. Refund needed.");
                DB::afterCommit(fn () => app(RequestRefund::class)->run($reservation->refresh(), $payment->captured_cents, RefundReason::Cancellation,
                    'Paid after the payment window closed; no car was free.'));
                Log::warning('Booking paid after expiry with no car free', ['reservation' => $reservation->number]);
            }
        }

        if ($confirm) {
            $reservation->fill(['status' => ReservationStatus::Confirmed, 'confirmed_at' => now(), 'payment_expires_at' => null]);
            ReservationHold::where('reservation_id', $reservation->id)->whereNull('released_at')->update(['released_at' => now()]);
        }
        $reservation->save();
        if ($confirm) {
            // "Agreement created · from booking": ready to sign online or at the counter.
            app(PrepareAgreement::class)->run($reservation);
            app(ScheduleInspection::class)->run($reservation, InspectionType::Pickup);
        }

        return $confirm;
    }
}
