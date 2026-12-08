<?php

namespace App\Mail;

use App\Enums\DriverApprovalStatus;
use App\Models\Driver;
use App\Models\Reservation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\URL;

/** Tells the renter the outcome of a driver check: approved, a new photo is needed, or rejected. Never includes the license image. */
class DriverReviewed extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public int $driverId, public ?int $reservationId) {}

    public function envelope(): Envelope
    {
        $driver = Driver::findOrFail($this->driverId);

        return new Envelope(subject: match ($driver->approval_status) {
            DriverApprovalStatus::Approved => "Driver approved — {$driver->first_name} is ready to drive",
            DriverApprovalStatus::NeedsNewPhoto => "We need a new license photo for {$driver->first_name}",
            default => "About {$driver->first_name}’s driver check",
        });
    }

    public function content(): Content
    {
        $reservation = $this->reservationId ? Reservation::with('vehicleClass')->find($this->reservationId) : null;

        return new Content(markdown: 'mail.driver-reviewed', with: [
            'driver' => Driver::findOrFail($this->driverId),
            'reservation' => $reservation,
            'site' => config('site'),
            'url' => $reservation ? URL::temporarySignedRoute('book.confirmation', now()->addDays(30), ['reservation' => $reservation->public_id]) : null,
        ]);
    }
}
