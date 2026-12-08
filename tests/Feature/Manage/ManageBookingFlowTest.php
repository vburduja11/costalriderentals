<?php

use App\Domain\Deposits\Actions\PlaceDepositHold;
use App\Domain\Manage\Actions\CancelBooking;
use App\Domain\Manage\Actions\ChangeBooking;
use App\Domain\Manage\Actions\StartManagePayment;
use App\Domain\Manage\Actions\UpdateDriverLicense;
use App\Domain\Manage\BookingAccess;
use App\Domain\Payments\Actions\RecordPayment;
use App\Enums\BookingChangeStatus;
use App\Enums\BookingChangeType;
use App\Enums\DepositStatus;
use App\Enums\DriverApprovalStatus;
use App\Enums\PaymentPurpose;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Mail\BookingCancelled;
use App\Mail\ManageBookingCode;
use App\Models\BookingAccessCode;
use App\Models\BookingChange;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    $this->fleet = siteFleet();
    // Minivan Jun 11–14 10:00, 3 days $387 + 6% tax = $410.22, paid in full.
    $this->reservation = paidWithSavedCard(confirmedBooking($this->fleet));
    $this->changes = app(ChangeBooking::class);
});

/** The renter pays the change on the fake Stripe; the webhook or return page records it. */
function payChange(BookingChange $change): void
{
    $session = app(StartManagePayment::class)->forChange($change);
    app(RecordPayment::class)->fromIntent(test()->gateway->pay((string) $session->payment->stripe_payment_intent_id));
}

describe('getting in', function () {
    it('finds the booking by number with the email or phone on it', function () {
        $access = app(BookingAccess::class);
        $this->reservation->customer->update(['phone' => '(850) 555-0100']);

        expect($access->find($this->reservation->number, 'JORDAN@example.com')?->id)->toBe($this->reservation->id)
            ->and($access->find(strtolower($this->reservation->number), '850-555-0100')?->id)->toBe($this->reservation->id)
            ->and($access->find(substr($this->reservation->number, 3), 'jordan@example.com')?->id)->toBe($this->reservation->id)
            ->and($access->find($this->reservation->number, 'someone@example.com'))->toBeNull()
            ->and($access->find('CR-99999', 'jordan@example.com'))->toBeNull();
    });

    it('emails a 6-digit code and a signed link, and lets the code in once', function () {
        $access = app(BookingAccess::class);
        $access->sendCode($this->reservation);

        $code = null;
        Mail::assertSent(ManageBookingCode::class, function (ManageBookingCode $mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('jordan@example.com') && str_contains($mail->url, '/manage/'.$this->reservation->public_id) && str_contains($mail->url, 'signature=');
        });
        expect($code)->toMatch('/^\d{6}$/')
            ->and(BookingAccessCode::sole()->code_hash)->not->toContain($code)
            ->and($access->verify($this->reservation, '000000') && $code !== '000000')->toBeFalse()
            ->and($access->verify($this->reservation, $code))->toBeTrue()
            ->and($access->isGranted($this->reservation))->toBeTrue()
            ->and($access->verify($this->reservation, $code))->toBeFalse();
    });

    it('locks a code after 5 wrong tries and expires it after 10 minutes', function () {
        $access = app(BookingAccess::class);
        $access->sendCode($this->reservation);
        $code = null;
        Mail::assertSent(ManageBookingCode::class, function ($m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $wrong = $code === '111111' ? '222222' : '111111';
        foreach (range(1, 5) as $i) {
            $access->verify($this->reservation, $wrong);
        }
        expect($access->verify($this->reservation, $code))->toBeFalse();

        $this->travel(61)->seconds();
        $access->sendCode($this->reservation);
        $this->travel(11)->minutes();
        Mail::assertSent(ManageBookingCode::class, 2);
        expect($access->verify($this->reservation, Mail::sent(ManageBookingCode::class)->last()->code))->toBeFalse();
    });

    it('waits a minute before sending another code', function () {
        $access = app(BookingAccess::class);
        $access->sendCode($this->reservation);
        $access->sendCode($this->reservation);

        Mail::assertSent(ManageBookingCode::class, 1);
        expect($access->waitSeconds($this->reservation))->toBeGreaterThan(50);
    });
});

describe('changing dates', function () {
    it('re-prices a longer trip and changes it only after the difference is paid', function () {
        $preview = $this->changes->preview($this->reservation, BookingChangeType::Dates, ['pickup_at' => '2027-06-11 10:00', 'return_at' => '2027-06-15 10:00']);
        expect($preview->ok())->toBeTrue()
            ->and($preview->oldTotalCents)->toBe(41022)
            ->and($preview->newTotalCents)->toBe(54696)
            ->and($preview->differenceCents())->toBe(13674);

        $change = $this->changes->request($this->reservation, BookingChangeType::Dates, ['pickup_at' => '2027-06-11 10:00', 'return_at' => '2027-06-15 10:00']);
        expect($change->status)->toBe(BookingChangeStatus::AwaitingPayment)
            ->and($this->reservation->refresh()->return_at->format('M j'))->toBe('Jun 14');

        payChange($change);

        $reservation = $this->reservation->refresh();
        expect($change->refresh()->status)->toBe(BookingChangeStatus::Applied)
            ->and($reservation->return_at->format('M j H:i'))->toBe('Jun 15 10:00')
            ->and($reservation->billable_days)->toBe(4)
            ->and($reservation->total_cents)->toBe(54696)
            ->and($reservation->paid_cents)->toBe(54696)
            ->and($reservation->balance_cents)->toBe(0)
            ->and($change->payment->purpose)->toBe(PaymentPurpose::Extension)
            ->and($change->payment->receipt_number)->not->toBeNull();
    });

    it('applies a shorter trip at once and puts the difference on the refunds list', function () {
        $change = $this->changes->request($this->reservation, BookingChangeType::Dates, ['pickup_at' => '2027-06-11 10:00', 'return_at' => '2027-06-13 10:00']);

        $reservation = $this->reservation->refresh();
        $refund = $reservation->refunds()->sole();
        expect($change->status)->toBe(BookingChangeStatus::Applied)
            ->and($reservation->total_cents)->toBe(27348)
            ->and($refund->amount_cents)->toBe(13674)
            ->and($refund->status)->toBe(RefundStatus::Pending)
            ->and($refund->reason)->toBe(RefundReason::BookingChanged);
    });

    it('says no when the car class is booked for the new dates', function () {
        Reservation::factory()->create(['vehicle_class_id' => $this->fleet['minivan']->id, 'status' => ReservationStatus::Confirmed,
            'pickup_at' => '2027-06-14 12:00', 'return_at' => '2027-06-18 10:00']);

        $preview = $this->changes->preview($this->reservation, BookingChangeType::Extend, ['return_at' => '2027-06-16 10:00']);
        expect($preview->ok())->toBeFalse()->and($preview->problems[0])->toContain('not available for those dates');
        expect(fn () => $this->changes->request($this->reservation, BookingChangeType::Extend, ['return_at' => '2027-06-16 10:00']))
            ->toThrow(ValidationException::class);
    });

    it('refunds the payment when the car is taken before the change is paid', function () {
        $change = $this->changes->request($this->reservation, BookingChangeType::Extend, ['return_at' => '2027-06-16 10:00']);
        Reservation::factory()->create(['vehicle_class_id' => $this->fleet['minivan']->id, 'status' => ReservationStatus::Confirmed,
            'pickup_at' => '2027-06-15 12:00', 'return_at' => '2027-06-18 10:00']);

        payChange($change);

        expect($change->refresh()->status)->toBe(BookingChangeStatus::Declined)
            ->and($this->reservation->refresh()->return_at->format('M j'))->toBe('Jun 14')
            ->and($this->reservation->refunds()->sole()->amount_cents)->toBe($change->payment->captured_cents);
    });

    it('extends a car that is already out, but only to a later return', function () {
        $this->reservation->update(['status' => ReservationStatus::CheckedOut, 'vehicle_id' => $this->fleet['minivan']->vehicles()->value('id')]);

        expect($this->changes->preview($this->reservation->refresh(), BookingChangeType::Extend, ['return_at' => '2027-06-13 10:00'])->problems[0])
            ->toContain('after your current one')
            ->and($this->changes->preview($this->reservation, BookingChangeType::Dates, ['pickup_at' => '2027-06-12 10:00', 'return_at' => '2027-06-15 10:00'])->problems[0])
            ->toContain('can no longer be changed online');

        payChange($this->changes->request($this->reservation, BookingChangeType::Extend, ['return_at' => '2027-06-15 10:00']));
        expect($this->reservation->refresh()->return_at->format('M j'))->toBe('Jun 15');
    });

    it('drops an extra that is not free for the new dates, and says so', function () {
        $booster = $this->fleet['booster'];
        $this->reservation->addons()->create(['addon_id' => $booster->id, 'quantity' => 1, 'unit_price_cents' => 900, 'total_cents' => 2700]);
        // Both boosters are taken on Jun 15.
        $other = Reservation::factory()->create(['vehicle_class_id' => $this->fleet['sedan']->id, 'status' => ReservationStatus::Confirmed,
            'pickup_at' => '2027-06-15 08:00', 'return_at' => '2027-06-17 10:00']);
        $other->addons()->create(['addon_id' => $booster->id, 'quantity' => 2, 'unit_price_cents' => 900, 'total_cents' => 3600]);

        $preview = $this->changes->preview($this->reservation->refresh(), BookingChangeType::Extend, ['return_at' => '2027-06-16 10:00']);
        expect($preview->ok())->toBeTrue()
            ->and($preview->warnings)->toBe(['Booster seat is not available for the new dates, so it comes off your booking.'])
            ->and($preview->addons)->toBe([]);
    });
});

describe('extras and drivers', function () {
    it('adds extras that are free, after payment', function () {
        $booster = $this->fleet['booster'];
        expect($this->changes->preview($this->reservation, BookingChangeType::Extras, ['addons' => [$booster->id => 3]])->problems[0])
            ->toBe('Only 2 × Booster seat left for your dates.');

        $change = $this->changes->request($this->reservation, BookingChangeType::Extras, ['addons' => [$booster->id => 1]]);
        expect($change->difference_cents)->toBe(2862); // $9 × 3 days + 6% tax
        payChange($change);

        expect($this->reservation->refresh()->addons()->sole()->quantity)->toBe(1)
            ->and($this->reservation->balance_cents)->toBe(0)
            ->and($change->refresh()->payment->purpose)->toBe(PaymentPurpose::AdditionalCharges);
    });

    it('adds a driver waiting for staff approval, with the fee from rule 3', function () {
        setPolicy(['drivers.additional_driver_fee' => 1500, 'drivers.additional_driver_fee_per' => 'trip', 'drivers.max_additional_drivers' => 2]);
        $driver = app(UpdateDriverLicense::class)->newDriver($this->reservation, [
            'full_name' => 'Sam Sample', 'dob' => '1988-02-03', 'license_region' => 'Florida, United States', 'license_expires' => '2030-01-01',
        ], ['front' => licensePhoto()->get(), 'back' => licensePhoto()->get()]);

        expect($driver->licenseImages()->count())->toBe(2)
            ->and(Storage::disk('local')->allFiles('licenses'))->toHaveCount(3);

        $change = $this->changes->request($this->reservation, BookingChangeType::Driver, ['driver_id' => $driver->id]);
        expect($change->difference_cents)->toBe(1590);
        payChange($change);

        $added = $this->reservation->refresh()->drivers()->wherePivot('role', 'additional')->sole();
        expect($added->id)->toBe($driver->id)
            ->and($added->approval_status)->toBe(DriverApprovalStatus::Pending)
            ->and($added->pivot->fee_cents)->toBe(1500);
    });

    it('will not price a driver while the fee is not set', function () {
        $driver = app(UpdateDriverLicense::class)->newDriver($this->reservation, [
            'full_name' => 'Sam Sample', 'dob' => '1988-02-03', 'license_region' => 'Florida', 'license_expires' => '2030-01-01',
        ], []);

        expect($this->changes->preview($this->reservation, BookingChangeType::Driver, ['driver_id' => $driver->id])->problems)
            ->toContain('We can not price this change online yet. Call us and we will help.');
    });

    it('takes a new license photo when staff asked for one', function () {
        $driver = $this->reservation->drivers()->sole();
        $driver->update(['approval_status' => DriverApprovalStatus::NeedsNewPhoto]);

        app(UpdateDriverLicense::class)->replacePhotos($this->reservation, $driver, ['front' => licensePhoto()->get()]);

        expect($driver->refresh()->approval_status)->toBe(DriverApprovalStatus::Pending)
            ->and($driver->licenseImages()->where('side', 'front')->count())->toBe(1);
    });
});

describe('paying and cancelling', function () {
    it('pays the balance of a part-paid booking', function () {
        $this->reservation->update(['paid_cents' => 10256, 'balance_cents' => 30766]);
        $session = app(StartManagePayment::class)->forBalance($this->reservation);
        $again = app(StartManagePayment::class)->forBalance($this->reservation->refresh());

        expect($again->payment->id)->toBe($session->payment->id)->and($session->payment->amount_cents)->toBe(30766);
        app(RecordPayment::class)->fromIntent($this->gateway->pay((string) $session->payment->stripe_payment_intent_id));

        expect($this->reservation->refresh()->balance_cents)->toBe(0)
            ->and(fn () => app(StartManagePayment::class)->forBalance($this->reservation))->toThrow(ValidationException::class, 'Nothing is owed');
    });

    it('cancels without promising a refund while rule 23 is not approved, and tells the office', function () {
        $manager = User::factory()->withRole(StaffRole::Manager)->create();
        $deposit = app(PlaceDepositHold::class)->run($this->reservation, $manager);

        expect(app(CancelBooking::class)->refundIfCancelledNow($this->reservation))->toBeNull();
        $refund = app(CancelBooking::class)->run($this->reservation->refresh(), 'Plans changed');

        expect($refund)->toBeNull()
            ->and($this->reservation->refresh()->status)->toBe(ReservationStatus::Cancelled)
            ->and($this->reservation->balance_cents)->toBe(0)
            ->and($this->reservation->refunds()->count())->toBe(0)
            ->and($deposit->refresh()->status)->toBe(DepositStatus::Released)
            ->and($this->reservation->inspections()->count())->toBe(0)
            ->and($manager->notifications()->sole()->data['title'])->toContain('decide the refund');
        Mail::assertQueued(BookingCancelled::class, fn ($m) => $m->refundCents === null);
    });

    it('cancels with the refund from rule 23', function () {
        setPolicy(['booking.free_cancellation_hours' => 48, 'booking.late_cancellation_refund_percent' => 50, 'booking.cancellation_wording' => 'Sample']);

        expect(app(CancelBooking::class)->run($this->reservation, 'Plans changed'))->toBe(41022)
            ->and($this->reservation->refunds()->sole()->amount_cents)->toBe(41022);
        Mail::assertQueued(BookingCancelled::class, fn ($m) => $m->refundCents === 41022);

        expect(fn () => app(CancelBooking::class)->run($this->reservation->refresh(), 'Again'))->toThrow(ValidationException::class);
    });
});
