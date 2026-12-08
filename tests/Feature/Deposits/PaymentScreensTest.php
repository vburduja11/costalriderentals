<?php

use App\Domain\Deposits\Actions\PlaceDepositHold;
use App\Domain\Refunds\Actions\RequestRefund;
use App\Enums\DepositStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Mike D.']);
    $this->reservation = paidWithSavedCard(confirmedBooking(siteFleet()));
    $this->paid = $this->reservation->payments()->sole();
    $this->actingAs($this->manager);
});

it('shows money taken, deposits on hold, refunds to send and failed payments', function () {
    app(PlaceDepositHold::class)->run($this->reservation, $this->manager);

    $this->get('/admin/payments?tab=all')->assertOk()
        ->assertSee('Payments &amp; deposits', false)
        ->assertSee('All card details stay with Stripe.')
        ->assertSee(['Taken today', '$410.22', 'Deposits on hold', 'Refunds to send', 'Failed payments'])
        ->assertSee('Deposit amount, when the hold is placed, what happens on long rentals and when it is released are not set yet.')
        ->assertSee(['Needs action', 'Paid', 'Refunds', 'All'])
        ->assertSee(['Jordan Sample', '#'.$this->reservation->number, 'Rental paid', 'Visa •••• 4242', 'Security deposit', 'On hold', 'Needs client approval']);
});

it('drops the rules note once the owner approves rules 8 to 11', function () {
    setPolicy(['money.deposit_amounts' => null, 'money.deposit_timing' => 'at_pickup', 'money.long_rental_deposit' => 'renew_hold', 'money.deposit_release_hours' => 48]);

    $this->get('/admin/payments')->assertOk()->assertDontSee('are not set yet');
});

it('opens every payments tab', function (string $tab, bool $paid, bool $deposit) {
    $hold = app(PlaceDepositHold::class)->run($this->reservation, $this->manager)->payment;
    $page = Livewire::test(ListPayments::class)->set('activeTab', $tab);

    $paid ? $page->assertCanSeeTableRecords([$this->paid]) : $page->assertCanNotSeeTableRecords([$this->paid]);
    $deposit ? $page->assertCanSeeTableRecords([$hold]) : $page->assertCanNotSeeTableRecords([$hold]);
})->with([
    'needs action' => ['needs', false, false],
    'deposits on hold' => ['hold', false, true],
    'paid' => ['paid', true, false],
    'refunds' => ['refunds', false, false],
    'all' => ['all', true, true],
]);

it('keeps part of a deposit after the return from the Review button', function () {
    $hold = app(PlaceDepositHold::class)->run($this->reservation, $this->manager)->payment;
    $this->reservation->update(['status' => ReservationStatus::Returned, 'total_cents' => 49022, 'balance_cents' => 8000]);

    Livewire::test(ListPayments::class)->set('activeTab', 'needs')
        ->assertCanSeeTableRecords([$hold])
        ->assertSee('Decide: keep or release')
        ->assertTableActionVisible('deposit', $hold)
        ->callTableAction('deposit', $hold, ['decision' => 'keep', 'amount' => '80.00', 'note' => 'Fuel'])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Kept $80.00, the rest goes back to the card');

    expect($hold->deposit->refresh()->status)->toBe(DepositStatus::PartiallyCaptured)
        ->and($this->reservation->refresh()->balance_cents)->toBe(0);
});

it('releases a deposit from the list', function () {
    $hold = app(PlaceDepositHold::class)->run($this->reservation, $this->manager)->payment;

    Livewire::test(ListPayments::class)->set('activeTab', 'hold')
        ->callTableAction('deposit', $hold, ['decision' => 'release'])
        ->assertNotified('Deposit released');

    expect($hold->deposit->refresh()->status)->toBe(DepositStatus::Released);
});

it('sends a refund that is due', function () {
    $this->reservation->update(['status' => ReservationStatus::Cancelled]);
    app(RequestRefund::class)->run($this->reservation, 15800, RefundReason::Cancellation);

    Livewire::test(ListPayments::class)->set('activeTab', 'needs')
        ->assertCanSeeTableRecords([$this->paid])
        ->assertSee(['Refund', 'Booking cancelled', '$158.00', 'Refund due'])
        ->callTableAction('sendRefund', $this->paid)
        ->assertNotified('Refund sent · $158.00');

    expect($this->paid->refunds()->sole()->status)->toBe(RefundStatus::Succeeded)
        ->and($this->paid->refresh()->refunded_cents)->toBe(15800);
});

it('refunds part of a payment from the Refund button', function () {
    Livewire::test(ListPayments::class)->set('activeTab', 'paid')
        ->callTableAction('refund', $this->paid, ['amount' => '25', 'reason' => 'goodwill', 'note' => 'Sorry for the wait'])
        ->assertHasNoTableActionErrors()
        ->assertNotified('Refund sent · $25.00');

    expect($this->paid->refresh()->refunded_cents)->toBe(2500);
    Livewire::test(ListPayments::class)->set('activeTab', 'refunds')->assertCanSeeTableRecords([$this->paid])->assertSee('Part refunded $25.00');
});

it('lets counter staff see payments but not move money', function () {
    $hold = app(PlaceDepositHold::class)->run($this->reservation, $this->manager)->payment;
    $this->actingAs($this->clerk);

    Livewire::test(ListPayments::class)->set('activeTab', 'all')
        ->assertCanSeeTableRecords([$this->paid, $hold])
        ->assertTableActionHidden('refund', $this->paid)
        ->assertTableActionHidden('deposit', $hold);
});

it('shows a declined card under Needs action', function () {
    $declined = Payment::create([
        'reservation_id' => $this->reservation->id, 'idempotency_key' => 'test-declined', 'purpose' => 'balance', 'amount_cents' => 13900, 'status' => 'requires_payment_method',
        'failure_code' => 'card_declined', 'card_brand' => 'visa', 'card_last4' => '0341',
    ]);

    Livewire::test(ListPayments::class)->set('activeTab', 'needs')
        ->assertCanSeeTableRecords([$declined])
        ->assertSee(['Card declined', 'Visa •••• 0341', '$139.00']);
});

it('exports payments as CSV', function () {
    Livewire::test(ListPayments::class)->callAction('export')->assertFileDownloaded('payments-'.now()->format('Y-m-d').'.csv');
});
