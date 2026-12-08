<?php

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Payments\Actions\EditCashPayment;
use App\Domain\Payments\Actions\RecordCashPayment;
use App\Domain\Payments\Actions\VoidCashPayment;
use App\Domain\Refunds\Actions\RequestRefund;
use App\Domain\Reports\ReportData;
use App\Domain\Settings\SettingStatus;
use App\Enums\DocumentType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use App\Filament\Resources\Payments\Pages\ListPayments;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Mail\PaymentReceipt;
use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Olivia Owner']);
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->reservation->update(['balance_cents' => 12000, 'paid_cents' => $this->reservation->total_cents - 12000]);
    setPolicy(['money.cash_enabled' => true]);
});

it('is off until the owner turns it on in rule 12', function () {
    setPolicy(['money.cash_enabled' => false]);
    expect(fn () => app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 5000))
        ->toThrow(ValidationException::class, 'Cash payments are turned off');

    setPolicy(['money.cash_enabled' => true], SettingStatus::NeedsClientApproval);
    expect(fn () => app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 5000))
        ->toThrow(ValidationException::class, 'Cash payments are turned off');

    $this->actingAs($this->clerk);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])->assertActionHidden('recordCash');
});

it('records cash up to the balance, updates the booking and issues a receipt marked paid in cash', function () {
    expect(fn () => app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 12001))
        ->toThrow(ValidationException::class, 'at most $120.00');
    expect(fn () => app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 50))
        ->toThrow(ValidationException::class, 'at least $1.00');

    $payment = app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 5000, 'Two $20s and a $10');

    expect($payment->method)->toBe(PaymentMethod::Cash)
        ->and($payment->status)->toBe(PaymentStatus::Succeeded)
        ->and($payment->captured_cents)->toBe(5000)
        ->and($payment->received_by)->toBe($this->clerk->id)
        ->and($payment->note)->toBe('Two $20s and a $10')
        ->and($payment->receipt_number)->toStartWith('INV-')
        ->and($payment->stripe_payment_intent_id)->toBeNull()
        ->and($payment->cardLabel())->toBe('Cash');
    expect($this->reservation->refresh()->balance_cents)->toBe(7000);

    $spec = app(MoneyDocuments::class)->html(app(MoneyDocuments::class)->spec(DocumentType::Receipt, $payment));
    expect($spec)->toContain('Paid in cash')->toContain('Received by')->toContain('Sarah T.')->not->toContain('Stripe');

    Mail::assertQueued(PaymentReceipt::class, fn (PaymentReceipt $m) => $m->paymentId === $payment->id);
    expect(Activity::where('description', 'Cash payment recorded')->where('causer_id', $this->clerk->id)->exists())->toBeTrue();
});

it('needs the take-payments permission', function () {
    Role::findByName(StaffRole::CounterStaff->value)->revokePermissionTo(StaffPermission::TakePayments->value);

    expect(fn () => app(RecordCashPayment::class)->run($this->reservation, $this->clerk->fresh(), 5000))->toThrow(AuthorizationException::class);
});

it('records cash from the booking page with the clerk as the receiver', function () {
    $this->actingAs($this->clerk);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertActionVisible('recordCash')
        ->mountAction('recordCash')
        ->assertActionDataSet(['received_by' => 'Sarah T.'])
        ->fillForm(['amount' => '120.00', 'note' => ''])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertNotified('Cash $120.00 recorded');

    expect($this->reservation->refresh()->balance_cents)->toBe(0)
        ->and($this->reservation->pickupBalanceBlock())->toBeNull();
});

it('lets only the owner edit or void a cash payment, with a logged reason for a void', function () {
    $payment = app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 5000);

    expect(fn () => app(EditCashPayment::class)->run($payment, $this->clerk, 6000, null))->toThrow(AuthorizationException::class)
        ->and(fn () => app(VoidCashPayment::class)->run($payment, $this->clerk, 'Counted wrong'))->toThrow(AuthorizationException::class);

    app(EditCashPayment::class)->run($payment, $this->owner, 6000, 'Recounted');
    expect($payment->refresh()->captured_cents)->toBe(6000)
        ->and($this->reservation->refresh()->balance_cents)->toBe(6000);
    expect(Activity::where('description', 'Cash payment edited')->sole()->properties->all())
        ->toMatchArray(['from_cents' => 5000, 'to_cents' => 6000]);

    expect(fn () => app(VoidCashPayment::class)->run($payment, $this->owner, ''))->toThrow(ValidationException::class);
    app(VoidCashPayment::class)->run($payment, $this->owner, 'Renter took the cash back and paid by card');

    $payment->refresh();
    expect($payment->voided_at)->not->toBeNull()
        ->and($payment->voided_by)->toBe($this->owner->id)
        ->and($payment->void_reason)->toBe('Renter took the cash back and paid by card')
        ->and($payment->status)->toBe(PaymentStatus::Canceled)
        ->and($this->reservation->refresh()->balance_cents)->toBe(12000);
    expect(Activity::where('description', 'Cash payment voided')->where('causer_id', $this->owner->id)->exists())->toBeTrue();
    $report = new ReportData('month', CarbonImmutable::now());
    expect($report->moneyIn(now()->subDay()->toImmutable(), now()->addDay()->toImmutable()))
        ->toBe((int) Payment::whereNull('voided_at')->whereNotNull('paid_at')->sum('captured_cents')); // the voided cash is not counted
    expect(fn () => app(VoidCashPayment::class)->run($payment, $this->owner, 'again'))->toThrow(ValidationException::class);
});

it('shows the owner the edit and void actions on the payments list, never staff', function () {
    $payment = app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 5000);

    $this->actingAs($this->clerk);
    Livewire::test(ListPayments::class)->set('activeTab', 'all')->assertTableActionHidden('voidCash', $payment)->assertTableActionHidden('editCash', $payment);

    $this->actingAs($this->owner);
    Livewire::test(ListPayments::class)->set('activeTab', 'all')
        ->assertTableActionVisible('voidCash', $payment)
        ->callTableAction('voidCash', $payment, ['reason' => 'Test entry'])
        ->assertHasNoTableActionErrors();
    expect($payment->refresh()->voided_at)->not->toBeNull();
});

it('never sends a card refund for cash', function () {
    Payment::query()->update(['status' => PaymentStatus::Canceled]); // only the cash payment can be refunded from
    app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 5000);

    expect(fn () => app(RequestRefund::class)->run($this->reservation->refresh(), 2000, RefundReason::Goodwill, 'Test'))
        ->toThrow(ValidationException::class);
});
