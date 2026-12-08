<?php

namespace App\Http\Controllers\Site;

use App\Domain\Manage\BookingAccess;
use App\Domain\Payments\Actions\RecordPayment;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Enums\BookingChangeStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Models\BookingChange;
use App\Models\Reservation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/** Stripe sends the renter back here after paying in Manage My Booking; the payment is checked with Stripe. */
final class ManagePaymentReturn
{
    public function __invoke(Request $request, Reservation $reservation, BookingAccess $access, PaymentGateway $gateway, RecordPayment $record): RedirectResponse
    {
        if (! $access->isGranted($reservation)) {
            return redirect()->route('manage');
        }
        $payment = $reservation->payments()->where('stripe_payment_intent_id', (string) $request->query('payment_intent'))->first();
        if ($payment === null) {
            return redirect()->route('manage.show', ['reservation' => $reservation->public_id]);
        }
        try {
            $payment = $record->fromIntent($gateway->retrieveIntent((string) $payment->stripe_payment_intent_id)) ?? $payment;
        } catch (PaymentGatewayException $e) {
            Log::warning('Could not check a Manage My Booking payment', ['reservation' => $reservation->number, 'error' => $e->getMessage()]);
        }

        $change = BookingChange::where('payment_id', $payment->id)->first();
        $back = redirect()->route('manage.show', ['reservation' => $reservation->public_id]);

        return match (true) {
            $payment->purpose === PaymentPurpose::DepositHold && $payment->status === PaymentStatus::RequiresCapture => $back->with('manage.done', 'Thank you. The deposit hold is on '.($payment->cardLabel() ?? 'your card').'. It is a hold, not a charge. Please hand the iPad back to the counter.'),
            $payment->purpose === PaymentPurpose::DepositHold && $payment->status !== PaymentStatus::Processing => $back->with('manage.problem', ($payment->failure_message ?? 'The card did not accept the deposit hold.').' Nothing was charged. Try another card or ask at the counter.'),
            $payment->status === PaymentStatus::Processing => $back->with('manage.done', 'Your payment is processing. We’ll update your booking as soon as your bank confirms it.'),
            $payment->status !== PaymentStatus::Succeeded => $back->with('manage.problem', ($payment->failure_message ?? 'The payment was not completed.').' You have not been charged.'),
            $change?->status === BookingChangeStatus::Declined => $back->with('manage.problem', 'Sorry, that change is no longer available. Your payment will be refunded in full.'),
            default => $back->with('manage.done', 'Paid, thank you! Your booking is updated and a receipt is on its way.'),
        };
    }
}
