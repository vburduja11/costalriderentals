<?php

use App\Mail\PickupReminder;
use App\Models\EmailLog;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/* The email log keeps each email's HTML, so staff can see exactly what the renter got (booking workspace › Emails). */

it('keeps the HTML of every email it logs', function () {
    Storage::fake('local');
    fakeGateway();
    $reservation = confirmedBooking(siteFleet());

    Mail::to('renter@example.com')->send(new PickupReminder($reservation->id));

    $log = EmailLog::where('reservation_id', $reservation->id)->latest('id')->firstOrFail();
    expect($log->status)->toBe('sent')
        ->and($log->html)->toContain('<html')->toContain('#'.$reservation->number);
});
