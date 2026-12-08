<?php

use App\Domain\Payments\Actions\ExpireUnpaidBookings;
use App\Domain\Payments\Actions\StartBookingPayment;
use App\Enums\PaymentPlan;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Booking\ExtrasStep;
use App\Livewire\Booking\PaymentStep;
use App\Livewire\Booking\ReviewStep;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\TaxRate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    $this->fleet = siteFleet();
    $this->gateway = fakeGateway();
    $this->hold = readyToPay($this->fleet);
    Mail::fake();
});

it('goes from the review step to payment', function () {
    $this->hold->update(['details' => [...$this->hold->details, 'acknowledged_at' => null]]);

    Livewire::test(ReviewStep::class, ['hold' => $this->hold])
        ->set('acknowledged', true)->call('proceed')
        ->assertRedirect(route('book.payment', $this->hold));
});

it('shows the plans, the deposit and the amount due', function () {
    Livewire::test(PaymentStep::class, ['hold' => $this->hold])
        ->assertSee('Secure payment')
        ->assertSee('Pay in full now')
        ->assertSee('Pay a reservation deposit')
        ->assertSee('Pay $102.56 now (25%) to confirm. The balance of $307.66 is due before pickup.')
        ->assertSee('$250.00')
        ->assertSee('Pay $410.22 securely')
        ->set('plan', 'part')
        ->assertSee('Pay $102.56 securely');
});

it('says so when the trip cannot be paid online yet', function () {
    TaxRate::query()->delete();

    Livewire::test(PaymentStep::class, ['hold' => $this->hold])
        ->assertSee('Online payment isn’t available for this trip yet')
        ->assertSee('Taxes and fees are not set yet.')
        ->assertDontSee('securely');
});

it('needs the authorization and card consent, then hands Stripe.js the client secret', function () {
    Livewire::test(PaymentStep::class, ['hold' => $this->hold])
        ->call('pay')->assertHasErrors(['authorize', 'saveCard'])
        ->set('authorize', true)->set('saveCard', true)->set('smsOptIn', true)
        ->call('pay')->assertHasNoErrors()
        ->assertDispatched('stripe-confirm', fn ($name, $params) => str_ends_with($params['clientSecret'], '_secret_fake')
            && str_contains($params['returnUrl'], '/book/confirmation/'));

    expect(Reservation::sole())->status->toBe(ReservationStatus::PendingPayment)->sms_opt_in->toBeTrue()
        ->and(session('booking.reservations'))->toBe([Reservation::sole()->public_id]);
});

it('is only open to the browser that placed the hold', function () {
    session()->forget('booking.holds');

    $this->get(route('book.payment', $this->hold))->assertNotFound();
});

it('confirms on return from Stripe even before the webhook arrives', function () {
    $session = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Full);
    session(['booking.reservations' => [$session->payment->reservation->public_id]]);
    $this->gateway->pay($session->payment->stripe_payment_intent_id);

    $this->get(route('book.confirmation', $session->payment->reservation->public_id))
        ->assertOk()
        ->assertSee('See you on the coast, Jordan!')
        ->assertSee($session->payment->reservation->number)
        ->assertSee('Paid in full · $410.22 · Visa •••• 4242')
        ->assertSee('Confirmation sent to jordan@example.com');

    expect(Reservation::sole()->status)->toBe(ReservationStatus::Confirmed);
});

it('sends a declined card back to the payment step with the reason', function () {
    $session = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Full);
    session(['booking.reservations' => [$session->payment->reservation->public_id]]);
    $this->gateway->decline($session->payment->stripe_payment_intent_id);

    $this->get(route('book.confirmation', $session->payment->reservation->public_id))
        ->assertRedirect(route('book.payment', $this->hold));

    Livewire::test(PaymentStep::class, ['hold' => $this->hold->refresh()])
        ->assertSee('Your card was declined. You have not been charged.');
});

it('opens the confirmation page from the signed email link, and nobody else', function () {
    $session = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Full);
    $this->gateway->pay($session->payment->stripe_payment_intent_id);
    $reservation = $session->payment->reservation;

    $this->get(route('book.confirmation', $reservation->public_id))->assertNotFound();
    $this->get(URL::temporarySignedRoute('book.confirmation', now()->addDay(), ['reservation' => $reservation->public_id]))->assertOk();
});

it('reopens the trip for changes when the customer goes back before paying', function () {
    $session = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Full);

    Livewire::test(ExtrasStep::class, ['hold' => $this->hold->refresh()])->assertSee('Enhance your trip');

    expect($this->hold->refresh())->reservation_id->toBeNull()->isLive()->toBeTrue()
        ->and(Reservation::sole())->status->toBe(ReservationStatus::Cancelled)->cancellation_reason->toBe('Changed before paying')
        ->and($session->payment->refresh()->status)->toBe(PaymentStatus::Canceled);
});

it('frees the car when a booking is not paid in time, but never under a payment that went through', function () {
    $unpaid = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Full);
    $other = ownedHold($this->fleet['sedan'], ['details' => $this->hold->details]);
    $paid = app(StartBookingPayment::class)->run($other, PaymentPlan::Full);
    $this->gateway->pay($paid->payment->stripe_payment_intent_id);

    $this->travel(16)->minutes();
    $this->artisan('bookings:expire-unpaid')->assertSuccessful();

    expect($unpaid->payment->reservation->refresh())->status->toBe(ReservationStatus::Cancelled)->cancellation_reason->toBe(ExpireUnpaidBookings::REASON)
        ->and($unpaid->payment->refresh()->status)->toBe(PaymentStatus::Canceled)
        ->and($paid->payment->reservation->refresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and(Payment::where('status', PaymentStatus::Succeeded)->count())->toBe(1);
});
