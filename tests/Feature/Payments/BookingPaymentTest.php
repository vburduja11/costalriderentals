<?php

use App\Domain\Payments\Actions\StartBookingPayment;
use App\Enums\AgreementStatus;
use App\Enums\PaymentPlan;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Mail\BookingConfirmed;
use App\Models\Customer;
use App\Models\NumberSequence;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\StripeEvent;
use App\Models\TaxRate;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->fleet = siteFleet();
    $this->gateway = fakeGateway();
    $this->hold = readyToPay($this->fleet);
    Mail::fake();
});

it('turns the hold into a booking waiting for payment and opens a PaymentIntent for the full total', function () {
    $session = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Full);

    $reservation = Reservation::sole();
    expect($reservation->status)->toBe(ReservationStatus::PendingPayment)
        ->and($reservation->number)->toStartWith('CR-')
        ->and($reservation->total_cents)->toBe(41022)
        ->and($reservation->tax_cents)->toBe(2322)
        ->and($reservation->balance_cents)->toBe(41022)
        ->and($reservation->deposit_cents)->toBe(25000)
        ->and($reservation->payment_plan)->toBe(PaymentPlan::Full)
        ->and($reservation->payment_expires_at->equalTo(now()->addMinutes(15)))->toBeTrue()
        ->and($reservation->checkout_details['renter']['full_name'])->toBe('Jordan Sample')
        ->and($reservation->lines()->count())->toBe(2)
        ->and($this->hold->refresh()->reservation_id)->toBe($reservation->id);

    $customer = Customer::sole();
    expect($customer->first_name)->toBe('Jordan')->and($customer->last_name)->toBe('Sample')
        ->and($customer->stripe_customer_id)->toStartWith('cus_fake_');

    $payment = $session->payment;
    expect($payment->amount_cents)->toBe(41022)
        ->and($payment->status)->toBe(PaymentStatus::RequiresPaymentMethod)
        ->and($payment->idempotency_key)->toBe("res:{$reservation->id}:booking:1")
        ->and($session->clientSecret)->toEndWith('_secret_fake')
        ->and($this->gateway->intents[$payment->stripe_payment_intent_id]->metadata)
        ->toMatchArray(['reservation' => $reservation->number, 'purpose' => 'booking']);
});

it('charges the part set by policy when the customer pays part now', function () {
    $session = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Part);

    expect($session->payment->amount_cents)->toBe(10256); // 25% of $410.22, rounded half up
});

it('reuses the same booking and PaymentIntent on a retry, and follows a change of plan', function () {
    $action = app(StartBookingPayment::class);
    $first = $action->run($this->hold, PaymentPlan::Full);
    $again = $action->run($this->hold->refresh(), PaymentPlan::Full);
    $part = $action->run($this->hold->refresh(), PaymentPlan::Part);

    expect(Reservation::count())->toBe(1)->and(Payment::count())->toBe(1)
        ->and($again->payment->id)->toBe($first->payment->id)
        ->and($part->payment->refresh()->amount_cents)->toBe(10256)
        ->and($this->gateway->intents[$first->payment->stripe_payment_intent_id]->amountCents)->toBe(10256)
        ->and($this->gateway->customersCreated)->toBe(1);
});

it('refuses plans the owner has not offered and trips that cannot be priced yet', function () {
    setPolicy(['money.booking_payment_plans' => ['full']]);
    expect(fn () => app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Part))
        ->toThrow(LogicException::class, 'not offered');

    setPolicy(['money.booking_payment_plans' => ['full', 'part']]);
    TaxRate::query()->delete();
    expect(fn () => app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Full))
        ->toThrow(LogicException::class, 'Taxes and fees are not set yet.');

    expect(Reservation::count())->toBe(0);
});

it('confirms a paid test booking from the Stripe webhook, once', function () {
    $session = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Full);
    $intent = $this->gateway->pay($session->payment->stripe_payment_intent_id);

    stripeWebhook('payment_intent.succeeded', ['id' => $intent->id, 'object' => 'payment_intent'], 'evt_paid_1')->assertOk();
    stripeWebhook('payment_intent.succeeded', ['id' => $intent->id, 'object' => 'payment_intent'], 'evt_paid_1')->assertOk();

    $reservation = Reservation::sole();
    expect($reservation->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->confirmed_at)->not->toBeNull()
        ->and($reservation->paid_cents)->toBe(41022)
        ->and($reservation->balance_cents)->toBe(0);

    $payment = $session->payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->receipt_number)->toBe('INV-2027-0001')
        ->and($payment->cardLabel())->toBe('Visa •••• 4242')
        ->and($payment->card_funding)->toBe('credit')
        ->and($this->hold->refresh()->released_at)->not->toBeNull();

    expect(StripeEvent::count())->toBe(1)->and(StripeEvent::sole()->processed_at)->not->toBeNull();
    // "Agreement created · from booking": one, ready to sign.
    expect($reservation->agreements()->sole())->status->toBe(AgreementStatus::ReadyToSign)->created_by->toBeNull();
    Mail::assertQueued(BookingConfirmed::class, 1);
    Mail::assertQueued(BookingConfirmed::class, fn (BookingConfirmed $m) => $m->hasTo('jordan@example.com'));
});

it('leaves a part-paid booking confirmed with the balance still due', function () {
    $session = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Part);
    $this->gateway->pay($session->payment->stripe_payment_intent_id);

    stripeWebhook('payment_intent.succeeded', ['id' => $session->payment->stripe_payment_intent_id])->assertOk();

    expect(Reservation::sole())->status->toBe(ReservationStatus::Confirmed)
        ->paid_cents->toBe(10256)->balance_cents->toBe(30766);
});

it('records a declined card without confirming anything', function () {
    $session = app(StartBookingPayment::class)->run($this->hold, PaymentPlan::Full);
    $this->gateway->decline($session->payment->stripe_payment_intent_id);

    stripeWebhook('payment_intent.payment_failed', ['id' => $session->payment->stripe_payment_intent_id])->assertOk();

    expect($session->payment->refresh())->status->toBe(PaymentStatus::RequiresPaymentMethod)
        ->failure_code->toBe('card_declined')
        ->and(Reservation::sole()->status)->toBe(ReservationStatus::PendingPayment);
    Mail::assertNothingQueued();
});

it('rejects webhooks without a valid Stripe signature', function () {
    stripeWebhook('payment_intent.succeeded', ['id' => 'pi_x'], secret: 'whsec_wrong')->assertStatus(400);
    $this->call('POST', '/stripe/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')->assertStatus(400);

    expect(StripeEvent::count())->toBe(0);
});

it('keeps events it does not handle, marked processed', function () {
    stripeWebhook('customer.created', ['id' => 'cus_123', 'object' => 'customer'])->assertOk();

    expect(StripeEvent::sole())->type->toBe('customer.created')->processed_at->not->toBeNull();
});

it('takes reservation and receipt numbers that never repeat', function () {
    $a = NumberSequence::take('test', 2027, 1);
    $b = NumberSequence::take('test', 2027, 1);
    $c = NumberSequence::take('test', 2028, 1);

    expect([$a, $b, $c])->toBe([1, 2, 1]);
});
