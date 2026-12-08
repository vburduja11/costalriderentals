<?php

use App\Domain\Deposits\Actions\PlaceDepositHold;
use App\Domain\Deposits\Actions\SettleDeposit;
use App\Domain\Inspections\Actions\ConfirmCardNames;
use App\Domain\Inspections\Actions\StartInspection;
use App\Domain\Manage\Actions\StartManagePayment;
use App\Domain\Manage\BookingAccess;
use App\Domain\Payments\Actions\StartDepositCard;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Enums\DepositStatus;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Livewire\Manage\ManageBooking;
use App\Models\Deposit;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Mia M.']);
    $this->reservation = paidWithSavedCard(readyForPickup(siteFleet(), $this->clerk));
    $this->reservation->update(['balance_cents' => 0, 'paid_cents' => $this->reservation->total_cents]);
});

/** The renter types another card into the Stripe form on the iPad; Stripe puts the hold on it. */
function enterDepositCard(Payment $payment, string $last4 = '0005'): Payment
{
    test()->gateway->authorize((string) $payment->stripe_payment_intent_id, $last4);
    stripeWebhook('payment_intent.amount_capturable_updated', ['id' => $payment->stripe_payment_intent_id])->assertOk();

    return $payment->refresh();
}

it('starts a card hold for the deposit amount that the renter confirms on the iPad', function () {
    $session = app(StartDepositCard::class)->run($this->reservation, $this->clerk);
    $payment = $session->payment;

    expect($payment->purpose)->toBe(PaymentPurpose::DepositHold)
        ->and($payment->is_deposit_card)->toBeTrue()
        ->and($payment->capture_method)->toBe('manual')
        ->and($payment->amount_cents)->toBe(25000)
        ->and($payment->deposit->status)->toBe(DepositStatus::Scheduled);
    $intent = $this->gateway->intents[$payment->stripe_payment_intent_id];
    expect($intent->amountCents)->toBe(25000)->and($session->clientSecret)->toEndWith('_secret_fake');
    expect($this->gateway->requests[$payment->stripe_payment_intent_id]->manualCapture)->toBeTrue()
        ->and($this->gateway->requests[$payment->stripe_payment_intent_id]->paymentMethodId)->toBeNull()
        ->and($this->gateway->requests[$payment->stripe_payment_intent_id]->saveCard)->toBeTrue();
});

it('holds the deposit on the new card and releases the hold on the saved card', function () {
    $old = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
    expect($old->status)->toBe(DepositStatus::Held);

    $payment = enterDepositCard(app(StartDepositCard::class)->run($this->reservation->refresh(), $this->clerk)->payment);

    $new = $payment->deposit->refresh();
    expect($new->status)->toBe(DepositStatus::Held)
        ->and($new->replaces_deposit_id)->toBe($old->id)
        ->and($old->refresh()->status)->toBe(DepositStatus::Released)
        ->and($this->reservation->refresh()->activeDeposit()->id)->toBe($new->id)
        ->and($payment->cardLabel())->toBe('Visa •••• 0005');
});

it('keeps and releases the deposit on whichever card holds it', function () {
    $payment = enterDepositCard(app(StartDepositCard::class)->run($this->reservation, $this->clerk)->payment);
    $deposit = $payment->deposit;
    $this->reservation->update(['balance_cents' => 4000]);

    app(SettleDeposit::class)->keep($deposit, 4000, $this->manager, 'Fuel');
    expect($this->gateway->intents[$payment->stripe_payment_intent_id]->status)->toBe(PaymentStatus::Succeeded)
        ->and($this->gateway->intents[$payment->stripe_payment_intent_id]->amountReceivedCents)->toBe(4000)
        ->and($deposit->refresh()->captured_cents)->toBe(4000);
});

it('renews a long-rental hold on the deposit card, not the booking card', function () {
    $payment = enterDepositCard(app(StartDepositCard::class)->run($this->reservation, $this->clerk)->payment);
    $payment->update(['stripe_payment_method_id' => 'pm_deposit_card']);

    $renewed = app(PlaceDepositHold::class)->run($this->reservation->refresh(), null, $payment->deposit);
    expect($renewed->payment->stripe_payment_method_id)->toBe('pm_deposit_card')
        ->and($renewed->payment->card_last4)->toBe('0005');
});

it('opens the card form on the iPad from the booking page, and says when the hold is on', function () {
    $this->actingAs($this->clerk);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertActionVisible('depositCard')
        ->callAction('depositCard')
        ->assertHasNoActionErrors();
    $payment = Payment::where('is_deposit_card', true)->sole();

    auth()->logout();
    app(BookingAccess::class)->grant($this->reservation);
    Livewire::withQueryParams(['deposit' => 'card'])->test(ManageBooking::class, ['reservation' => $this->reservation])
        ->assertSee(['Card for the security deposit', 'Hold $250.00', 'a hold, not a charge']);

    $this->gateway->authorize((string) $payment->stripe_payment_intent_id, '0005');
    $this->get(route('manage.paid', ['reservation' => $this->reservation->public_id, 'payment_intent' => $payment->stripe_payment_intent_id]))
        ->assertSessionHas('manage.done', fn (string $m) => str_contains($m, 'deposit hold is on Visa •••• 0005'));
    expect($payment->deposit->refresh()->status)->toBe(DepositStatus::Held);
});

it('waits for the deposit card before the pickup, then asks for the card-name tick', function () {
    $session = app(StartDepositCard::class)->run($this->reservation, $this->clerk);
    expect(fn () => app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk))
        ->toThrow(ValidationException::class, 'Finish the deposit card on the iPad');

    enterDepositCard($session->payment, '0005');
    expect(fn () => app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk))
        ->toThrow(ValidationException::class, 'in the renter’s or a listed driver’s name');

    app(ConfirmCardNames::class)->run($this->reservation->refresh(), $this->clerk);
    expect(app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk)->status)->toBe(InspectionStatus::InProgress)
        ->and(Deposit::where('status', DepositStatus::Held)->count())->toBe(1);
});

it('never puts the hold on a card the payment did not save, which Stripe refuses to reuse', function () {
    $this->reservation->payments()->update(['card_saved' => false]);

    expect(fn () => app(PlaceDepositHold::class)->run($this->reservation->refresh(), $this->manager))
        ->toThrow(ValidationException::class, 'Use “Use another card for the deposit”');
});

it('saves the card when the renter pays from Manage booking, so the deposit can use it', function () {
    $this->reservation->update(['balance_cents' => 5_000]);

    $session = app(StartManagePayment::class)->forBalance($this->reservation->refresh());

    expect($session->payment->card_saved)->toBeTrue()
        ->and($this->gateway->requests[$session->payment->stripe_payment_intent_id]->saveCard)->toBeTrue();
});

it('tells staff when Stripe refuses the hold for a reason that is not the card', function (string $stripe, string $staff) {
    expect(PlaceDepositHold::reason(new PaymentGatewayException($stripe)))->toBe($staff);
})->with([
    'unsaved card' => ['The provided PaymentMethod was previously used with a PaymentIntent without Customer attachment. It may not be used again.', 'The booking card was not saved for later use, so Stripe won’t hold the deposit on it.'],
    'account features' => ['This account is not eligible for the requested card features.', 'Stripe refused the hold because of the account setup, not the card.'],
    'real decline' => ['Your card was declined.', 'The card declined the hold.'],
]);

it('tells staff when Stripe can not start the deposit card form, and leaves the deposit as it was', function () {
    $before = $this->reservation->activeDeposit();
    $this->gateway->failCreates = 'Keys for idempotent requests can only be used with the same parameters.';

    expect(fn () => app(StartDepositCard::class)->run($this->reservation, $this->clerk))
        ->toThrow(ValidationException::class, 'Stripe could not open the card form');
    expect(Payment::where('is_deposit_card', true)->count())->toBe(0)
        ->and(Deposit::where('reservation_id', $this->reservation->id)->count())->toBe($before ? 1 : 0)
        ->and($this->reservation->activeDeposit()?->status)->toBe($before?->status);
});

it('shows the Stripe problem on the booking page instead of an error page', function () {
    $this->actingAs($this->clerk);
    $this->gateway->failCreates = 'Stripe is having a moment.';
    $this->reservation->customer->update(['stripe_customer_id' => null]); // the first call to Stripe fails

    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->callAction('depositCard')
        ->assertNotified('Stripe could not open the card form: Stripe is having a moment. Try again in a minute.');
    expect(Payment::where('is_deposit_card', true)->count())->toBe(0);
});

it('shows the deposit actually held on the booking page, even when the booking was made before deposits were set', function () {
    $this->reservation->update(['deposit_cents' => 0]); // booked before the client approved deposit amounts
    $payment = app(StartDepositCard::class)->run($this->reservation, $this->clerk)->payment;
    enterDepositCard($payment);

    $this->actingAs($this->clerk);
    $html = Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])->html();
    $row = str($html)->after('<dt>Security deposit</dt>')->before('</dd>')->stripTags()->squish()->toString();
    expect($row)->toBe('$250.00 · On hold');
});
