<?php

use App\Domain\Manage\BookingAccess;
use App\Enums\DriverApprovalStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Manage\FindBooking;
use App\Livewire\Manage\ManageBooking;
use App\Mail\ManageBookingCode;
use App\Models\Driver;
use App\Models\Payment;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->gateway = fakeGateway();
    $this->fleet = siteFleet();
    $this->reservation = paidWithSavedCard(confirmedBooking($this->fleet));
});

function openBooking(): Testable
{
    app(BookingAccess::class)->grant(test()->reservation);

    return Livewire::test(ManageBooking::class, ['reservation' => test()->reservation]);
}

it('finds the booking and lets the emailed code in', function () {
    $this->get('/manage')->assertOk()->assertSee(['Find your reservation', 'Send my code', 'Codes expire in 10 minutes.']);

    $page = Livewire::test(FindBooking::class)
        ->set('number', 'CR-12')->set('contact', 'jordan@example.com')->call('sendCode')
        ->assertSee('We couldn’t find that booking. Check the number in your confirmation email.')
        ->set('number', $this->reservation->number)->call('sendCode')
        ->assertHasNoErrors()
        ->assertSee(['Enter the 6-digit code', 'Sent to j•••@example.com']);

    $code = Mail::sent(ManageBookingCode::class)->first()->code;
    $page->set('code', $code === '123456' ? '654321' : '123456')->call('verify')->assertSee('That code is not right or has expired.')
        ->set('code', $code)->call('verify')
        ->assertRedirect(route('manage.show', ['reservation' => $this->reservation->public_id]));
    expect(app(BookingAccess::class)->isGranted($this->reservation))->toBeTrue();
});

it('opens from the signed email link, and not without it', function () {
    $this->get('/manage/'.$this->reservation->public_id)->assertRedirect('/manage');

    $this->get(app(BookingAccess::class)->link($this->reservation))->assertOk()
        ->assertSee(['Reservation '.$this->reservation->number, 'Toyota Sienna · Jun 11 – Jun 14', 'Pickup in 10 days'])
        ->assertSee(['Booked', 'Agreement signed', 'Deposit released', 'Trip details', 'Drivers &amp; verification', 'Extras', 'Payments &amp; deposit'], false)
        ->assertSee(['Jordan Sample', 'Primary renter', 'Manual review', 'Rental payment', 'Visa •••• 4242', '$410.22', 'Paid'])
        ->assertSee(['Change dates', 'Extend rental', 'Add equipment', 'Update drivers', 'Cancel booking', 'Documents', 'Need help?']);
    // Then the same browser can come back without the link for a while.
    $this->get('/manage/'.$this->reservation->public_id)->assertOk();
    $this->travel(3)->hours();
    $this->get('/manage/'.$this->reservation->public_id)->assertRedirect('/manage');
});

it('changes the dates, takes the difference with the Payment Element, then updates the booking', function () {
    $page = openBooking()->call('open', 'dates')
        ->assertSet('newReturn', '2027-06-14T10:00')
        ->set('newReturn', '2027-06-15T10:00')
        ->assertSee(['Change your dates', 'is available for the new dates.', 'Current total', '$410.22', '4 days, recalculated', '$546.96', 'Difference due', '$136.74', 'Pay $136.74 &amp; confirm'], false)
        ->call('confirmChange')
        ->assertDispatched('manage-pay')
        ->assertSee(['Pay $136.74', 'Your booking changes only after the payment succeeds.']);

    $payment = Payment::where('purpose', 'extension')->sole();
    $this->gateway->pay((string) $payment->stripe_payment_intent_id);
    $this->get(route('manage.paid', ['reservation' => $this->reservation->public_id, 'payment_intent' => $payment->stripe_payment_intent_id]))
        ->assertRedirect(route('manage.show', ['reservation' => $this->reservation->public_id]))
        ->assertSessionHas('manage.done');

    expect($this->reservation->refresh()->return_at->format('M j'))->toBe('Jun 15')->and($this->reservation->total_cents)->toBe(54696);
});

it('shows why dates can not change', function () {
    openBooking()->call('open', 'dates')->set('newReturn', '2027-06-10T10:00')
        ->assertSee('The return must be after the pickup.')
        ->assertSee('Keep current dates');
});

it('shortens the trip at once and says the refund is coming', function () {
    openBooking()->call('open', 'extend')->call('open', 'dates')->set('newReturn', '2027-06-13T10:00')
        ->assertSee(['Back to your card', '$136.74', 'Confirm change'])
        ->call('confirmChange')
        ->assertSet('panel', null)
        ->assertSee('Done. Your booking is updated; we’ll refund $136.74 to your card.');
});

it('offers quick extend buttons', function () {
    openBooking()->call('open', 'extend')->assertSee(['Extend your rental', 'Current return: Mon, Jun 14 · 10:00 AM', '+1 day', '+2 days', '+1 week'])
        ->call('extendBy', 2)->assertSet('newReturn', '2027-06-16T10:00')->assertSee('$273.48');
});

it('adds equipment', function () {
    $booster = $this->fleet['booster'];
    openBooking()->call('open', 'extras')->assertSee(['Add equipment', 'Booster seat'])
        ->set("addonQty.{$booster->id}", 1)
        ->assertSee(['Difference due', '$28.62'])
        ->call('confirmChange')->assertDispatched('manage-pay');
});

it('adds a driver with license photos', function () {
    setPolicy(['drivers.additional_driver_fee' => 1500, 'drivers.additional_driver_fee_per' => 'trip', 'drivers.max_additional_drivers' => 2]);
    config(['livewire.temporary_file_upload.cleanup' => false]);

    openBooking()->call('open', 'driver')->assertSee(['Add a driver', 'Photos are stored encrypted'])
        ->assertSee('$15.90')
        ->call('confirmChange')->assertHasErrors(['driver.full_name', 'front', 'back'])
        ->set('driver.full_name', 'Sam Sample')->set('driver.dob', '1988-02-03')->set('driver.license_expires', '2030-01-01')
        ->set('front', licensePhoto('front.jpg'))->set('back', licensePhoto('back.jpg'))
        ->call('confirmChange')->assertHasNoErrors()->assertDispatched('manage-pay');

    expect(Driver::where('first_name', 'Sam')->sole()->licenseImages()->count())->toBe(2);
});

it('takes a new license photo when staff asked for one', function () {
    config(['livewire.temporary_file_upload.cleanup' => false]);
    $driver = $this->reservation->drivers()->sole();
    $driver->update(['approval_status' => DriverApprovalStatus::NeedsNewPhoto, 'rejection_reason' => 'The back of the license is blurry.']);

    openBooking()->assertSee(['New photo needed', 'The back of the license is blurry.'])
        ->call('open', 'license', $driver->id)
        ->set('back', licensePhoto('back.jpg'))->call('uploadLicense')
        ->assertSee('Thanks! We got the new photo.');

    expect($driver->refresh()->approval_status)->toBe(DriverApprovalStatus::Pending);
});

it('shows the refund before cancelling, and cancels', function () {
    openBooking()->call('open', 'cancel')
        ->assertSee(['Cancel your booking', 'Refund confirmed by our team', 'Needs client approval', 'Keep my booking'])
        ->set('cancelReason', 'Plans changed')->call('cancelBooking')
        ->assertSee('Your booking is cancelled. We emailed you the details.')
        ->assertDontSee('Change dates');

    expect($this->reservation->refresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('shows the rule 23 refund once it is approved', function () {
    setPolicy(['booking.free_cancellation_hours' => 48, 'booking.late_cancellation_refund_percent' => 50, 'booking.cancellation_wording' => 'Sample']);

    openBooking()->call('open', 'cancel')->assertSee('You’ll get $410.22 back');
});

it('pays a balance', function () {
    $this->reservation->update(['paid_cents' => 10256, 'balance_cents' => 30766]);

    openBooking()->assertSee(['Balance due: $307.66', 'Pay $307.66'])->call('payBalance')->assertDispatched('manage-pay')->assertSee('Pay $307.66');
});

it('does not let another browser use the payment return page', function () {
    $this->get(route('manage.paid', ['reservation' => $this->reservation->public_id, 'payment_intent' => 'pi_x']))->assertRedirect('/manage');
});

it('tells the renter when Stripe can not start the payment, instead of an error page', function () {
    $this->reservation->update(['paid_cents' => 10256, 'balance_cents' => 30766]);
    $this->reservation->customer->update(['stripe_customer_id' => null]);
    $this->gateway->failCreates = "Keys for idempotent requests can only be used with the same parameters they were first used with. Try using a key other than 'customer:10'.";
    $before = $this->reservation->payments()->count();

    openBooking()->call('payBalance')
        ->assertHasErrors(['change' => 'We could not start the payment just now. Please try again in a minute, or call us.'])
        ->assertNotDispatched('manage-pay');
    expect($this->reservation->payments()->count())->toBe($before); // nothing half-made
});

it('tells the renter when Stripe can not start the payment for a change', function () {
    $booster = $this->fleet['booster'];
    $this->gateway->failCreates = 'Stripe is having a moment.';

    openBooking()->call('open', 'extras')->set("addonQty.{$booster->id}", 1)
        ->call('confirmChange')
        ->assertHasErrors(['change' => 'We could not start the payment just now. Please try again in a minute, or call us.'])
        ->assertNotDispatched('manage-pay');
});

it('sends a fresh code at once when the last one was already used, but not while one is still waiting', function () {
    $access = app(BookingAccess::class);
    $access->sendCode($this->reservation);
    $first = Mail::sent(ManageBookingCode::class)->last()->code;

    // Still waiting to be used: no second email within the minute.
    $access->sendCode($this->reservation);
    expect(Mail::sent(ManageBookingCode::class))->toHaveCount(1)
        ->and($access->waitSeconds($this->reservation))->toBeGreaterThan(0);

    // Used on one device; on another device, straight away, the renter asks again and gets a working code.
    expect($access->verify($this->reservation, $first))->toBeTrue()
        ->and($access->waitSeconds($this->reservation))->toBe(0);
    $access->sendCode($this->reservation);
    $second = Mail::sent(ManageBookingCode::class)->last()->code;
    expect(Mail::sent(ManageBookingCode::class))->toHaveCount(2)
        ->and($access->verify($this->reservation, $second))->toBeTrue();
});
