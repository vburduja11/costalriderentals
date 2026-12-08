<?php

use App\Domain\Booking\LineKind;
use App\Domain\Deposits\Actions\CheckDeposits;
use App\Domain\Deposits\Actions\PlaceDepositHold;
use App\Domain\Deposits\Actions\SettleDeposit;
use App\Domain\Drivers\LicenseVault;
use App\Domain\Inspections\Actions\StartInspection;
use App\Domain\Payments\Actions\RecordPayment;
use App\Domain\Payments\Actions\StartBookingPayment;
use App\Domain\Payments\Gateway\RefundData;
use App\Domain\Refunds\Actions\RequestRefund;
use App\Domain\Refunds\Actions\SendRefund;
use App\Domain\Refunds\RefundPolicy;
use App\Enums\DepositStatus;
use App\Enums\InspectionType;
use App\Enums\LicenseSide;
use App\Enums\PaymentPlan;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Models\Deposit;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Mike D.']);
});

/** Rules 8 and 9 approved, holds placed at pickup. */
function approveDepositRules(string $timing = 'at_pickup'): void
{
    setPolicy(['money.deposit_amounts' => null, 'money.deposit_timing' => $timing]);
}

describe('deposit holds', function () {
    beforeEach(function () {
        $this->reservation = paidWithSavedCard(confirmedBooking(siteFleet()));
    });

    it('puts the deposit on hold on the card saved at booking, only once', function () {
        $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
        $again = app(PlaceDepositHold::class)->run($this->reservation->refresh(), $this->manager);

        $payment = $deposit->payment;
        expect($again->id)->toBe($deposit->id)
            ->and($deposit->status)->toBe(DepositStatus::Held)
            ->and($deposit->amount_cents)->toBe(25000)
            ->and($deposit->expires_at)->not->toBeNull()
            ->and($payment->purpose)->toBe(PaymentPurpose::DepositHold)
            ->and($payment->capture_method)->toBe('manual')
            ->and($payment->status)->toBe(PaymentStatus::RequiresCapture)
            ->and($payment->card_last4)->toBe('4242')
            ->and($payment->captured_cents)->toBe(0)
            ->and($this->gateway->intents[$payment->stripe_payment_intent_id]->paymentMethodId)->toBe('pm_fake_card');
        // A hold is not money taken.
        expect($this->reservation->refresh()->paid_cents)->toBe(41022);
    });

    it('lets only managers and the owner handle deposits', function () {
        expect(fn () => app(PlaceDepositHold::class)->run($this->reservation, $this->clerk))->toThrow(AuthorizationException::class);
    });

    it('never invents a deposit amount', function () {
        $this->reservation->update(['deposit_cents' => 0]);
        $this->reservation->vehicleClass->update(['deposit_cents' => null]);

        expect(fn () => app(PlaceDepositHold::class)->run($this->reservation->refresh(), $this->manager))
            ->toThrow(ValidationException::class, 'Needs client approval');
        expect(Deposit::count())->toBe(0);
    });

    it('records a declined hold', function () {
        $this->gateway->declineNextSavedCard = true;
        $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);

        expect($deposit->status)->toBe(DepositStatus::Failed)
            ->and($deposit->payment->failure_code)->toBe('card_declined');
    });

    it('places nothing by itself while rules 8 and 9 are not approved', function () {
        $assigned = $this->reservation;
        $assigned->update(['vehicle_id' => Vehicle::where('vehicle_class_id', $assigned->vehicle_class_id)->value('id')]);
        app(StartInspection::class)->run($assigned->refresh(), InspectionType::Pickup, $this->clerk);

        expect(Deposit::count())->toBe(0);
    });

    it('holds the deposit when the pickup inspection starts (rule 9 at pickup), and stops the car going out when declined', function () {
        approveDepositRules('at_pickup');
        $this->reservation->update(['vehicle_id' => Vehicle::where('vehicle_class_id', $this->reservation->vehicle_class_id)->value('id')]);

        $this->gateway->declineNextSavedCard = true;
        expect(fn () => app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk))
            ->toThrow(ValidationException::class, 'The card declined the hold.');

        app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk);
        expect($this->reservation->activeDeposit()?->status)->toBe(DepositStatus::Held);
    });

    it('keeps part of the deposit for what is owed, and Stripe gives back the rest', function () {
        $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
        $this->reservation->update(['status' => ReservationStatus::Returned, 'total_cents' => 49022, 'balance_cents' => 8000]);

        expect(fn () => app(SettleDeposit::class)->keep($deposit->refresh(), 9000, $this->manager))
            ->toThrow(ValidationException::class, 'Keep between $0.01 and $80.00');

        app(SettleDeposit::class)->keep($deposit->refresh(), 8000, $this->manager, 'Fuel and late return');

        $deposit->refresh();
        $reservation = $this->reservation->refresh();
        expect($deposit->status)->toBe(DepositStatus::PartiallyCaptured)
            ->and($deposit->captured_cents)->toBe(8000)
            ->and($deposit->released_cents)->toBe(17000)
            ->and($deposit->payment->status)->toBe(PaymentStatus::Succeeded)
            ->and($deposit->payment->captured_cents)->toBe(8000)
            ->and($deposit->payment->receipt_number)->not->toBeNull()
            ->and($reservation->paid_cents)->toBe(49022)
            ->and($reservation->balance_cents)->toBe(0);
    });

    it('refuses to keep a deposit when nothing is owed', function () {
        $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);

        expect(fn () => app(SettleDeposit::class)->keep($deposit, 1000, $this->manager))->toThrow(ValidationException::class, 'Nothing is owed');
    });

    it('releases the hold', function () {
        $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
        app(SettleDeposit::class)->release($deposit, $this->manager, 'Clean return');

        expect($deposit->refresh()->status)->toBe(DepositStatus::Released)
            ->and($deposit->released_cents)->toBe(25000)
            ->and($this->gateway->intents[$deposit->payment->stripe_payment_intent_id]->status)->toBe(PaymentStatus::Canceled)
            ->and(fn () => app(SettleDeposit::class)->release($deposit, $this->manager))->toThrow(ValidationException::class, 'not on hold');
    });

    it('renews a hold that would run out while the car is still out (rule 10)', function () {
        setPolicy(['money.long_rental_deposit' => 'renew_hold']);
        $old = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
        $old->update(['expires_at' => now()->addHours(12)]);
        $this->reservation->update(['status' => ReservationStatus::CheckedOut, 'return_at' => now()->addDays(5)]);

        expect(app(CheckDeposits::class)->run()['renewed'])->toBe(1);

        $new = $this->reservation->activeDeposit();
        expect($old->refresh()->status)->toBe(DepositStatus::Released)
            ->and($new?->id)->not->toBe($old->id)
            ->and($new?->status)->toBe(DepositStatus::Held)
            ->and($new?->replaces_deposit_id)->toBe($old->id);
    });

    it('leaves a long rental hold for staff while rule 10 is not approved', function () {
        $old = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
        $old->update(['expires_at' => now()->addHours(12)]);
        $this->reservation->update(['status' => ReservationStatus::CheckedOut, 'return_at' => now()->addDays(5)]);

        expect(app(CheckDeposits::class)->run())->toBe(['renewed' => 0, 'released' => 0, 'expired' => 0])
            ->and($old->refresh()->status)->toBe(DepositStatus::Held);
    });

    it('notices a hold that Stripe let lapse', function () {
        $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
        $this->gateway->cancelIntent($deposit->payment->stripe_payment_intent_id);
        $deposit->update(['expires_at' => now()->subMinute()]);

        expect(app(CheckDeposits::class)->run()['expired'])->toBe(1)
            ->and($deposit->refresh()->status)->toBe(DepositStatus::Expired);
    });

    it('keeps the deposit in step with Stripe webhooks', function () {
        $deposit = app(PlaceDepositHold::class)->run($this->reservation, $this->manager);
        $intentId = $deposit->payment->stripe_payment_intent_id;
        $this->gateway->cancelIntent($intentId);

        stripeWebhook('payment_intent.canceled', ['id' => $intentId, 'object' => 'payment_intent'])->assertOk();

        expect($deposit->refresh()->status)->toBe(DepositStatus::Expired)
            // A hold is never a booking payment: no receipt, nothing added to paid.
            ->and($deposit->payment->receipt_number)->toBeNull()
            ->and($this->reservation->refresh()->paid_cents)->toBe(41022);
    });
});

it('places the hold right after the booking is paid when rule 9 says at booking', function () {
    $hold = readyToPay(siteFleet());
    approveDepositRules('at_booking');
    app(LicenseVault::class)->storeForHold(licensePhoto(), $hold, 'renter', LicenseSide::Front);
    $session = app(StartBookingPayment::class)->run($hold, PaymentPlan::Full);

    app(RecordPayment::class)->fromIntent($this->gateway->pay($session->payment->stripe_payment_intent_id));

    $reservation = Reservation::sole();
    expect($reservation->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->activeDeposit()?->status)->toBe(DepositStatus::Held)
        ->and($reservation->activeDeposit()?->amount_cents)->toBe(25000);
});

it('releases the deposit after a clean, paid return once rule 11 time has passed', function () {
    $reservation = paidWithSavedCard(readyForPickup(siteFleet(), $this->clerk));
    setPolicy(['money.deposit_release_hours' => 48]);
    $deposit = app(PlaceDepositHold::class)->run($reservation, $this->manager);
    runInspection($reservation->refresh(), InspectionType::Pickup, $this->clerk, 27_150, 8);
    runInspection($reservation->refresh(), InspectionType::Return, $this->clerk, 27_400, 8);
    $reservation->refresh()->update(['balance_cents' => 0]);

    $this->travel(47)->hours();
    expect(app(CheckDeposits::class)->run()['released'])->toBe(0);

    $this->travel(2)->hours();
    expect(app(CheckDeposits::class)->run()['released'])->toBe(1)
        ->and($deposit->refresh()->status)->toBe(DepositStatus::Released)
        ->and($deposit->note)->toContain('automatically');
});

it('never releases by itself while rule 11 is not approved', function () {
    $reservation = paidWithSavedCard(readyForPickup(siteFleet(), $this->clerk));
    $deposit = app(PlaceDepositHold::class)->run($reservation, $this->manager);
    runInspection($reservation->refresh(), InspectionType::Pickup, $this->clerk, 27_150, 8);
    runInspection($reservation->refresh(), InspectionType::Return, $this->clerk, 27_400, 8);

    $this->travel(30)->days();
    app(CheckDeposits::class)->run();

    expect($deposit->refresh()->status)->toBe(DepositStatus::Held);
});

describe('refunds', function () {
    beforeEach(function () {
        $this->reservation = paidWithSavedCard(confirmedBooking(siteFleet()));
    });

    it('puts a refund on the list, then sends it back to the card', function () {
        $refunds = app(RequestRefund::class)->run($this->reservation, 15800, RefundReason::Goodwill, 'Late delivery', $this->manager);
        expect($refunds)->toHaveCount(1)
            ->and($refunds->first()->status)->toBe(RefundStatus::Pending)
            ->and($this->reservation->payments()->first()->refundableCents())->toBe(41022 - 15800);

        $refund = app(SendRefund::class)->run($refunds->first(), $this->manager);
        $again = app(SendRefund::class)->run($refund->refresh(), $this->manager);

        $reservation = $this->reservation->refresh();
        expect($refund->status)->toBe(RefundStatus::Succeeded)
            ->and($refund->stripe_refund_id)->toStartWith('re_fake_')
            ->and($again->stripe_refund_id)->toBe($refund->stripe_refund_id)
            ->and($this->gateway->refunds)->toHaveCount(1)
            ->and($refund->payment->refunded_cents)->toBe(15800)
            ->and($reservation->refunded_cents)->toBe(15800)
            // Goodwill lowers the trip price, so the balance due does not change.
            ->and($reservation->total_cents)->toBe(41022 - 15800)
            ->and($reservation->balance_cents)->toBe(0)
            ->and($reservation->lines()->where('kind', LineKind::Discount)->sole()->amount_cents)->toBe(-15800);
    });

    it('never refunds more than was paid', function () {
        expect(fn () => app(RequestRefund::class)->run($this->reservation, 41023, RefundReason::Other, null, $this->manager))
            ->toThrow(ValidationException::class, 'Refund between $0.01 and $410.22');
        app(RequestRefund::class)->run($this->reservation, 41022, RefundReason::Other, null, $this->manager);
        expect(fn () => app(RequestRefund::class)->run($this->reservation, 1, RefundReason::Other, null, $this->manager))
            ->toThrow(ValidationException::class, 'Refund between $0.01 and $0.00');
    });

    it('lets only managers and the owner refund', function () {
        expect(fn () => app(RequestRefund::class)->run($this->reservation, 100, RefundReason::Other, null, $this->clerk))
            ->toThrow(AuthorizationException::class);
    });

    it('refunds a cancelled booking in full and clears the balance', function () {
        $this->reservation->update(['status' => ReservationStatus::Cancelled]);
        $refund = app(RequestRefund::class)->run($this->reservation, 41022, RefundReason::Cancellation)->sole();

        app(SendRefund::class)->run($refund, $this->manager);

        expect($this->reservation->refresh())->refunded_cents->toBe(41022)->balance_cents->toBe(0)->total_cents->toBe(41022);
    });

    it('updates a refund that fails later from the Stripe webhook', function () {
        $refund = app(SendRefund::class)->run(app(RequestRefund::class)->run($this->reservation, 5000, RefundReason::Overcharge, null, $this->manager)->sole(), $this->manager);
        $this->gateway->refunds[$refund->stripe_refund_id] = new RefundData($refund->stripe_refund_id, RefundStatus::Failed, 5000, null, 'expired_or_canceled_card');

        stripeWebhook('refund.failed', ['id' => $refund->stripe_refund_id, 'object' => 'refund'])->assertOk();

        expect($refund->refresh()->status)->toBe(RefundStatus::Failed)
            ->and($refund->failure_message)->toBe('expired_or_canceled_card');
    });

    it('marks a refund Stripe refuses as failed', function () {
        $refund = app(RequestRefund::class)->run($this->reservation, 5000, RefundReason::Other, null, $this->manager)->sole();
        $refund->payment->update(['stripe_payment_intent_id' => 'pi_missing']);

        expect(fn () => app(SendRefund::class)->run($refund->refresh(), $this->manager))->toThrow(ValidationException::class, 'could not send');
        expect($refund->refresh()->status)->toBe(RefundStatus::Failed);
    });
});

describe('refund rules', function () {
    beforeEach(function () {
        $this->reservation = paidWithSavedCard(confirmedBooking(siteFleet()));
        $this->policy = app(RefundPolicy::class);
    });

    it('leaves the amount to staff while rules 7 and 23 are not approved', function () {
        expect($this->policy->forCancellation($this->reservation, now()))->toBeNull()
            ->and($this->policy->forDriverRejected($this->reservation))->toBeNull();
    });

    it('follows the cancellation deadline (rule 23)', function () {
        setPolicy(['booking.free_cancellation_hours' => 48, 'booking.late_cancellation_refund_percent' => 50, 'booking.cancellation_wording' => 'Sample wording']);

        expect($this->policy->forCancellation($this->reservation, $this->reservation->pickup_at->subHours(49)))->toBe(41022)
            ->and($this->policy->forCancellation($this->reservation, $this->reservation->pickup_at->subHours(47)))->toBe(20511);
    });

    it('follows the rejected driver rule (rule 7)', function () {
        setPolicy(['drivers.rejected_driver_refund' => 'partial', 'drivers.rejected_driver_refund_percent' => 80]);
        expect($this->policy->forDriverRejected($this->reservation))->toBe(32818);

        setPolicy(['drivers.rejected_driver_refund' => 'none']);
        // Rule approval needs every setting: the percent is not required for "none".
        expect($this->policy->forDriverRejected($this->reservation))->toBe(0);
    });
});
