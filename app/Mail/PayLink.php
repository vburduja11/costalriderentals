<?php

namespace App\Mail;

use App\Domain\Manage\BookingAccess;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Send pay link" from the workspace: the balance, paid in Manage My Booking with the Stripe Payment Element. */
class PayLink extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public int $reservationId) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Pay for your booking — '.Reservation::findOrFail($this->reservationId)->number);
    }

    public function content(): Content
    {
        $reservation = Reservation::with(['customer', 'vehicleClass'])->findOrFail($this->reservationId);

        return new Content(markdown: 'mail.pay-link', with: [
            'reservation' => $reservation, 'site' => config('site'),
            'url' => app(BookingAccess::class)->link($reservation),
        ]);
    }
}
