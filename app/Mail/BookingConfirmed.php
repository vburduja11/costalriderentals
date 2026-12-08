<?php

namespace App\Mail;

use App\Domain\Manage\BookingAccess;
use App\Models\Payment;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/** Booking confirmation, with the payment receipt when there is one (staff bookings may be paid later). Sent through our own SMTP server. */
class BookingConfirmed extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public int $reservationId, public ?int $paymentId) {}

    public function envelope(): Envelope
    {
        $reservation = Reservation::findOrFail($this->reservationId);

        return new Envelope(subject: "You're booked — {$reservation->number}");
    }

    public function content(): Content
    {
        $reservation = Reservation::with(['vehicleClass', 'customer', 'lines', 'pickupPlace', 'returnPlace'])->findOrFail($this->reservationId);

        return new Content(markdown: 'mail.booking-confirmed', with: [
            'reservation' => $reservation,
            'payment' => $this->paymentId !== null ? Payment::findOrFail($this->paymentId) : null,
            'site' => config('site'),
            'url' => URL::temporarySignedRoute('book.confirmation', now()->addDays(90), ['reservation' => $reservation->public_id]),
            'manageUrl' => app(BookingAccess::class)->link($reservation),
        ]);
    }
}
