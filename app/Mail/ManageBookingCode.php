<?php

namespace App\Mail;

use App\Domain\Manage\BookingAccess;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** The one-time code for Manage My Booking, sent at once (not queued: the renter is waiting for it). */
class ManageBookingCode extends Mailable
{
    use Queueable;

    public function __construct(public int $reservationId, public string $code, public string $url) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Your code: {$this->code} — Coastal Ride booking");
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.manage-booking-code', with: [
            'reservation' => Reservation::with('customer')->findOrFail($this->reservationId),
            'minutes' => BookingAccess::CODE_MINUTES, 'days' => BookingAccess::LINK_DAYS, 'site' => config('site'),
        ]);
    }
}
