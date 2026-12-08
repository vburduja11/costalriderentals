<?php

use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\LineKind;
use App\Domain\Booking\TripWindow;
use App\Domain\Documents\MoneyDocuments;
use App\Domain\Manage\Actions\CancelBooking;
use App\Domain\Manage\Actions\StartManagePayment;
use App\Domain\Manage\BookingAccess;
use App\Domain\Operations\CalendarData;
use App\Domain\Operations\TodayBoard;
use App\Domain\Payments\Actions\RecordCashPayment;
use App\Domain\Refunds\Actions\RequestRefund;
use App\Domain\Refunds\Actions\SendRefund;
use App\Domain\Reservations\Actions\AddCharge;
use App\Domain\Reservations\ReservationProgress;
use App\Enums\DeliveryJobStatus;
use App\Enums\DepositStatus;
use App\Enums\DocumentType;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Livewire\Manage\ManageBooking;
use App\Models\Deposit;
use App\Models\Document;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * The same booking tells the same story everywhere: the balance is total − payments + refunds on the
 * booking, the receipt PDF, the dashboard, the workspace and Manage My Booking; a car's bookings,
 * availability and calendar bars agree; cancelling leaves nothing behind.
 */

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    setPolicy(['money.cash_enabled' => true]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    $this->reservation = paidWithSavedCard(readyForPickup(siteFleet(), $this->clerk));
    $this->travelTo($this->reservation->pickup_at->copy()->subDay());
});

/** What the records say: payments taken (not deposit holds, not voided) and refunds sent. */
function ledger(Reservation $r): array
{
    $paid = (int) Payment::where('reservation_id', $r->id)->where('status', PaymentStatus::Succeeded)->whereNull('voided_at')
        ->where('purpose', '!=', PaymentPurpose::DepositHold)->sum('captured_cents');
    $refunded = (int) $r->refunds()->where('status', RefundStatus::Succeeded)->sum('amount_cents');

    return ['paid' => $paid, 'refunded' => $refunded, 'balance' => max(0, $r->total_cents - $paid + $refunded)];
}

/** Checks the booking against its records and every screen that shows its balance. */
function assertSameStoryEverywhere(Reservation $r, ?Payment $latest = null): void
{
    $r->refresh();
    $l = ledger($r);
    expect($r->paid_cents)->toBe($l['paid'], 'paid on the booking')
        ->and($r->refunded_cents)->toBe($l['refunded'], 'refunded on the booking')
        ->and($r->balance_cents)->toBe($l['balance'], 'balance = total − payments + refunds');

    $due = Money::format($l['balance']);
    $paid = ReservationProgress::for($r)->isPaid();
    expect($paid)->toBe($l['balance'] === 0, 'paid / unpaid');

    // Dashboard › Needs you: an unpaid pickup within 48 hours shows what is still to pay.
    $needs = collect((new TodayBoard)->needsYou(20))->filter(fn ($i) => $i['reservation']?->id === $r->id && $i['action'] === 'pay-link');
    expect($needs->isNotEmpty())->toBe($l['balance'] > 0, 'dashboard unpaid item');
    if ($l['balance'] > 0) {
        expect($needs->first()['title'])->toBe($due.' still to pay');
    }

    // Workspace header and Manage My Booking.
    $workspace = test()->actingAs(test()->clerk)->get(ReservationResource::getUrl('view', ['record' => $r]));
    $workspace->assertSee($l['balance'] > 0 ? $due.' due' : 'Paid in full');
    app(BookingAccess::class)->grant($r);
    $manage = Livewire::test(ManageBooking::class, ['reservation' => $r]);
    $l['balance'] > 0 ? $manage->assertSee('Balance due: '.$due) : $manage->assertDontSee('Balance due:');

    // The receipt PDF of the latest payment prints the same balance.
    if ($latest !== null) {
        $docs = app(MoneyDocuments::class);
        $html = $docs->html($docs->spec(DocumentType::Receipt, $latest->refresh()));
        expect($html)->toContain('Balance due')->toContain($due);
    }
}

function payByCard(int $cents, string $last4): Payment
{
    $session = app(StartManagePayment::class)->forBalance(test()->reservation->refresh(), $cents);
    test()->gateway->pay((string) $session->payment->stripe_payment_intent_id, $last4);
    stripeWebhook('payment_intent.succeeded', ['id' => $session->payment->stripe_payment_intent_id])->assertOk();

    return $session->payment->refresh();
}

it('keeps the balance the same on the booking, receipt, dashboard, workspace and Manage My Booking through card, split, cash and refund', function () {
    $r = $this->reservation;
    assertSameStoryEverywhere($r, $r->payments()->firstOrFail());

    app(AddCharge::class)->run($r, LineKind::Other, 'Beach chairs', 30_000, $this->clerk);
    assertSameStoryEverywhere($r);

    $first = payByCard(10_000, '4242');            // Stripe webhook, first card
    assertSameStoryEverywhere($r, $first);

    $second = payByCard(15_000, '5555');           // second card (split)
    assertSameStoryEverywhere($r, $second);

    $cash = app(RecordCashPayment::class)->run($r->refresh(), $this->clerk, 5_000, 'Cash at the counter');
    assertSameStoryEverywhere($r, $cash);
    expect($r->refresh()->balance_cents)->toBe(0);

    $refund = app(RequestRefund::class)->runOn($second, 2_000, RefundReason::Overcharge, 'Chairs not used');
    app(SendRefund::class)->run($refund, $this->owner);
    if ($refund->refresh()->status !== RefundStatus::Succeeded) {
        stripeWebhook('refund.updated', ['id' => $refund->stripe_refund_id, 'status' => 'succeeded', 'payment_intent' => $second->stripe_payment_intent_id, 'amount' => 2_000])->assertOk();
    }
    expect($refund->refresh()->status)->toBe(RefundStatus::Succeeded);
    assertSameStoryEverywhere($r);
});

it('keeps a car’s availability, its bookings and the calendar in step', function () {
    $r = $this->reservation->refresh();
    $car = $r->vehicle;
    $during = new TripWindow(CarbonImmutable::instance($r->pickup_at)->addHour(), CarbonImmutable::instance($r->return_at)->subHour());
    $after = new TripWindow(CarbonImmutable::instance($r->return_at)->addDays(3), CarbonImmutable::instance($r->return_at)->addDays(5));
    $availability = app(AvailabilityService::class);
    $bars = fn () => collect((new CalendarData)->timeline(CarbonImmutable::instance($r->pickup_at)->startOfDay(), 7))
        ->firstWhere(fn ($row) => $row['vehicle']?->id === $car->id)['bars'];

    expect($availability->isCarFree($car, $during))->toBeFalse()
        ->and($availability->isCarFree($car, $during, ignoreReservationId: $r->id))->toBeTrue()
        ->and($availability->isCarFree($car, $after))->toBeTrue()
        ->and(collect($bars())->pluck('reservation')->all())->toContain($r->id)
        ->and($car->reservations()->pluck('id')->all())->toContain($r->id);

    app(CancelBooking::class)->run($r, 'Plans changed', $this->owner, 0);

    expect($availability->isCarFree($car, $during))->toBeTrue()
        ->and(collect($bars())->pluck('reservation')->all())->not->toContain($r->id);
});

it('leaves no orphaned payments, documents, holds or calendar bars when a booking is cancelled', function () {
    $r = $this->reservation->refresh();
    app(MoneyDocuments::class)->ensure(DocumentType::Receipt, $r->payments()->firstOrFail());
    app(MoneyDocuments::class)->ensure(DocumentType::Confirmation, $r);

    app(CancelBooking::class)->run($r, 'Plans changed', $this->owner, 0);

    // Payments, refunds, deposits and documents stay with the booking (kept for the records), never loose.
    expect(Payment::whereDoesntHave('reservation')->count())->toBe(0, 'payments without a booking')
        ->and(Deposit::whereDoesntHave('reservation')->count())->toBe(0, 'deposits without a booking')
        ->and(Document::whereNull('reservation_id')->count())->toBe(0, 'documents without a booking')
        ->and(Document::where('reservation_id', $r->id)->count())->toBeGreaterThanOrEqual(3, 'documents kept with the booking')
        ->and(ReservationHold::whereNull('released_at')->where('expires_at', '>', now())->whereNull('reservation_id')->count())->toBe(0, 'open holds')
        ->and($r->deposits()->whereIn('status', [DepositStatus::Held, DepositStatus::Scheduled])->count())->toBe(0, 'deposits still held')
        ->and($r->deliveryJobs()->where('status', DeliveryJobStatus::ToDo)->count())->toBe(0, 'delivery jobs still to do')
        ->and(collect((new CalendarData)->timeline(CarbonImmutable::instance($r->pickup_at)->startOfDay(), 7))->pluck('bars')->flatten(1)->pluck('reservation')->all())->not->toContain($r->id);
});

it('refuses to delete a booking that has money records, so nothing is left without its booking', function () {
    // Bookings are only ever soft-deleted; a hard delete is refused by the database while money records point at it.
    expect(fn () => $this->reservation->forceDelete())->toThrow(QueryException::class);
    expect(Reservation::find($this->reservation->id))->not->toBeNull();
});

it('offers no way to delete a booking in the admin', function () {
    $this->actingAs($this->owner);

    expect(ReservationResource::canDelete($this->reservation))->toBeFalse();
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])->assertActionDoesNotExist('delete');
});
