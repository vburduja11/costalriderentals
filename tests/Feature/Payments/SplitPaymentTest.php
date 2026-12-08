<?php

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Inspections\Actions\ConfirmCardNames;
use App\Domain\Inspections\Actions\StartInspection;
use App\Domain\Manage\Actions\StartManagePayment;
use App\Domain\Manage\BookingAccess;
use App\Domain\Reservations\ReservationProgress;
use App\Enums\DocumentType;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\PaymentPurpose;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Livewire\Manage\ManageBooking;
use App\Mail\PaymentReceipt;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->reservation->update(['paid_cents' => $this->reservation->total_cents - 30000, 'balance_cents' => 30000]);
});

/** The renter pays part of the balance with a card; Stripe tells us through the webhook. */
function payPart(int $cents, string $last4): Payment
{
    $session = app(StartManagePayment::class)->forBalance(test()->reservation->refresh(), $cents);
    test()->gateway->pay((string) $session->payment->stripe_payment_intent_id, $last4);
    stripeWebhook('payment_intent.succeeded', ['id' => $session->payment->stripe_payment_intent_id])->assertOk();

    return $session->payment->refresh();
}

it('takes part of the balance, between $1 and what is owed', function () {
    expect(fn () => app(StartManagePayment::class)->forBalance($this->reservation, 50))->toThrow(ValidationException::class, 'at least $1.00')
        ->and(fn () => app(StartManagePayment::class)->forBalance($this->reservation, 30001))->toThrow(ValidationException::class, 'at most $300.00');

    $session = app(StartManagePayment::class)->forBalance($this->reservation, 10000);
    expect($session->payment->amount_cents)->toBe(10000)
        ->and($session->payment->purpose)->toBe(PaymentPurpose::Balance)
        ->and($this->gateway->intents[$session->payment->stripe_payment_intent_id]->amountCents)->toBe(10000);
});

it('splits the balance across two cards, with a receipt each, and is paid only at $0', function () {
    $first = payPart(10000, '4242');
    $r = $this->reservation->refresh();
    expect($r->balance_cents)->toBe(20000)
        ->and((new ReservationProgress($r))->isPaid())->toBeFalse();

    $second = payPart(20000, '5555');
    expect($this->reservation->refresh()->balance_cents)->toBe(0)
        ->and((new ReservationProgress($this->reservation))->isPaid())->toBeTrue()
        ->and($first->stripe_payment_intent_id)->not->toBe($second->stripe_payment_intent_id);

    Mail::assertQueued(PaymentReceipt::class, fn (PaymentReceipt $m) => $m->paymentId === $first->id);
    Mail::assertQueued(PaymentReceipt::class, fn (PaymentReceipt $m) => $m->paymentId === $second->id);

    // The last receipt is the final invoice: it lists every payment with the card.
    $docs = app(MoneyDocuments::class);
    $html = $docs->html($docs->spec(DocumentType::Receipt, $second));
    expect($html)->toContain('Payments on this booking')->toContain('Visa •••• 4242')->toContain('Visa •••• 5555')->toContain('$100.00')->toContain('$200.00');
});

it('counts a payment once even when Stripe sends the event twice', function () {
    $payment = payPart(10000, '4242');
    stripeWebhook('payment_intent.succeeded', ['id' => $payment->stripe_payment_intent_id])->assertOk();

    expect($this->reservation->refresh()->balance_cents)->toBe(20000);
    Mail::assertQueued(PaymentReceipt::class, 1);
});

it('refunds the extra when two payments land at once for more than the balance', function () {
    $a = app(StartManagePayment::class)->forBalance($this->reservation->refresh(), 20000);
    $b = app(StartManagePayment::class)->forBalance($this->reservation->refresh(), 25000);
    $this->gateway->pay((string) $a->payment->stripe_payment_intent_id, '4242');
    $this->gateway->pay((string) $b->payment->stripe_payment_intent_id, '5555');
    stripeWebhook('payment_intent.succeeded', ['id' => $a->payment->stripe_payment_intent_id])->assertOk();
    stripeWebhook('payment_intent.succeeded', ['id' => $b->payment->stripe_payment_intent_id])->assertOk();

    expect($this->reservation->refresh()->balance_cents)->toBe(0);
    $refund = Refund::sole();
    expect($refund->amount_cents)->toBe(15000)
        ->and($refund->payment_id)->toBe($b->payment->id)
        ->and($refund->reason)->toBe(RefundReason::Overcharge)
        ->and($refund->status)->toBe(RefundStatus::Pending);
});

it('offers "pay part of the balance" on Manage My Booking', function () {
    app(BookingAccess::class)->grant($this->reservation);
    Livewire::test(ManageBooking::class, ['reservation' => $this->reservation])
        ->assertSee(['Balance due: $300.00', 'Pay part of the balance'])
        ->set('partAmount', '0.50')->call('payPart')->assertHasErrors('partAmount')
        ->set('partAmount', '400')->call('payPart')->assertHasErrors('partAmount')
        ->set('partAmount', '125.50')->call('payPart')->assertHasNoErrors()
        ->assertDispatched('manage-pay')
        ->assertSee('Pay $125.50');

    expect(Payment::where('purpose', 'balance')->latest('id')->first()->amount_cents)->toBe(12550);
});

it('makes staff confirm the names on the cards before a pickup paid with more than one card', function () {
    payPart(10000, '4242');
    payPart(20000, '5555');

    expect(fn () => app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk))
        ->toThrow(ValidationException::class, 'in the renter’s or a listed driver’s name');

    app(ConfirmCardNames::class)->run($this->reservation->refresh(), $this->clerk);
    expect(Activity::where('description', 'Card names checked')->where('causer_id', $this->clerk->id)->exists())->toBeTrue()
        ->and(app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk)->status)->toBe(InspectionStatus::InProgress);
});

it('asks for the card-name tick in the check-out window', function () {
    payPart(10000, '4242');
    payPart(20000, '5555');

    $this->actingAs($this->clerk);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->mountAction('checkOut')
        ->assertMountedActionModalSee(['Visa •••• 4242', 'Visa •••• 5555'])
        ->callMountedAction()
        ->assertHasActionErrors(['cards_match'])
        ->fillForm(['cards_match' => true])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertRedirect();

    expect($this->reservation->refresh()->cards_confirmed_by)->toBe($this->clerk->id);
});

it('does not ask when one card paid for everything', function () {
    payPart(30000, '4242');

    expect(app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk)->status)->toBe(InspectionStatus::InProgress);
});
