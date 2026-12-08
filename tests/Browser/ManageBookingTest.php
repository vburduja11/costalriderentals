<?php

use App\Domain\Manage\BookingAccess;
use App\Enums\ReservationStatus;
use App\Mail\ManageBookingCode;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** Spec I9 / I10 phase 10: "Customer self-service browser tests pass" (Figma MB-01, MB-02, MB-03, MB-M1). */
beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->fleet = siteFleet();
    $this->reservation = paidWithSavedCard(confirmedBooking($this->fleet));
});

it('finds the booking with the emailed code and shortens the trip on desktop', function () {
    $page = visit('/manage')->resize(1440, 1000)
        ->assertSee('Find your reservation')
        ->fill('@number', $this->reservation->number)
        ->fill('@contact', 'jordan@example.com')
        ->click('@send-code')
        ->assertSee('Enter the 6-digit code')
        ->screenshot(filename: 'phase10-1-find');

    $code = Mail::sent(ManageBookingCode::class)->last()->code;
    $page->type('@digit-0', $code)
        ->click('@verify')
        ->assertSee('Reservation '.$this->reservation->number)
        ->assertSee('Trip details')
        ->screenshot(fullPage: true, filename: 'phase10-2-dashboard')
        ->click('@open-dates')
        ->assertSee('Change your dates')
        ->fill('@new-return', '2027-06-13T10:00')
        ->assertSee('Back to your card')
        ->screenshot(filename: 'phase10-3-dates')
        ->click('@confirm-change')
        ->assertSee('we’ll refund $136.74 to your card');

    expect($this->reservation->refresh()->return_at->format('M j'))->toBe('Jun 13');
});

it('shows the booking and cancels it on a phone', function () {
    visit(app(BookingAccess::class)->link($this->reservation))->resize(390, 844)
        ->assertSee('Reservation '.$this->reservation->number)
        ->screenshot(filename: 'phase10-m1-phone')
        ->click('@open-extend')
        ->assertSee('Extend your rental')
        ->click('@extend-1')
        ->assertSee('Difference due')
        ->screenshot(filename: 'phase10-m2-extend')
        ->click('Keep current dates')
        ->click('@open-cancel')
        ->assertSee('Refund confirmed by our team')
        ->click('@confirm-cancel')
        ->assertSee('Your booking is cancelled.');

    expect($this->reservation->refresh()->status)->toBe(ReservationStatus::Cancelled);
});
