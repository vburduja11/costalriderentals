<?php

namespace App\Http\Controllers\Site;

use App\Domain\Payments\Actions\RecordPayment;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Domain\Settings\Policy;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\ReservationHold;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Where Stripe sends the customer back (Figma 07, states 97:4162). The payment is
 * checked with Stripe here too, so the page is right even before the webhook lands.
 * Open to the browser that booked, or to a signed link from the confirmation email.
 */
class BookingConfirmation
{
    public function __invoke(Request $request, Reservation $reservation, PaymentGateway $gateway, RecordPayment $record, Policy $policy): View|RedirectResponse
    {
        $owned = session('booking.reservations', []);
        abort_unless($request->hasValidSignature() || (is_array($owned) && in_array($reservation->public_id, $owned, true)), 404);

        $payment = $reservation->payments()->where('purpose', PaymentPurpose::Booking)->latest('id')->first();
        if ($reservation->status === ReservationStatus::PendingPayment && $payment?->stripe_payment_intent_id !== null) {
            try {
                $payment = $record->fromIntent($gateway->retrieveIntent($payment->stripe_payment_intent_id)) ?? $payment;
            } catch (PaymentGatewayException $e) {
                Log::warning('Could not check a payment on return', ['reservation' => $reservation->number, 'error' => $e->getMessage()]);
            }
            $reservation->refresh();
        }

        $hold = ReservationHold::where('reservation_id', $reservation->id)->first();

        if ($reservation->status === ReservationStatus::PendingPayment && $payment?->status !== PaymentStatus::Processing && $hold !== null) {
            // Not paid (declined, or 3-D Secure not completed): back to the payment step with the reason.
            session()->flash('booking.payment_problem', $payment?->failure_message
                ? $payment->failure_message.' You have not been charged. Try again or use another card.'
                : 'Your payment was not completed. You have not been charged. Please try again.');

            return redirect()->route('book.payment', ['hold' => $hold->public_id]);
        }

        if ($reservation->status === ReservationStatus::Cancelled) {
            session()->flash('booking.notice', 'That booking was not paid in time, so the car was released. Check availability again to book.');

            return redirect()->route('book');
        }

        $reservation->load(['vehicleClass.showcase.photos', 'customer', 'addons.addon', 'pickupPlace', 'returnPlace']);

        return view('site.booking.confirmation', [
            'reservation' => $reservation,
            'payment' => $payment,
            'processing' => $reservation->status === ReservationStatus::PendingPayment,
            'details' => $reservation->checkout_details ?? [],
            'depositTiming' => $policy->value('money.deposit_timing'),
            'site' => config('site'),
        ]);
    }
}
