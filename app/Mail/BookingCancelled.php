<?php

namespace App\Mail;

use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** "Your booking is cancelled", with the refund when there is one. */
class BookingCancelled extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param  int|null  $refundCents  null: the office decides the refund (rule 23 not approved) */
    public function __construct(public int $reservationId, public ?int $refundCents) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Booking cancelled — '.Reservation::findOrFail($this->reservationId)->number);
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.booking-cancelled', with: [
            'reservation' => Reservation::with(['customer', 'vehicleClass', 'payments'])->findOrFail($this->reservationId),
            'refund' => $this->refundCents, 'site' => config('site'),
        ]);
    }
}
