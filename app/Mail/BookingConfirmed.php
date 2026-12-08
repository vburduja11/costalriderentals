<?php

namespace App\Mail;

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Manage\BookingAccess;
use App\Domain\Settings\Policy;
use App\Enums\DocumentType;
use App\Models\Payment;
use App\Models\Reservation;
use App\Support\CalendarFile;
use App\Support\Money;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Facades\URL;

/** Figma Email 1 "Booking confirmed", with the confirmation PDF, the invoice when paid, and an .ics file. Staff bookings may be paid later. */
class BookingConfirmed extends CustomerEmail
{
    public function __construct(public int $reservationId, public ?int $paymentId) {}

    protected function details(): array
    {
        $r = Reservation::with(['vehicleClass', 'vehicle', 'customer', 'drivers', 'addons.addon', 'pickupPlace'])->findOrFail($this->reservationId);
        $payment = $this->paymentId !== null ? Payment::findOrFail($this->paymentId) : null;
        $docs = app(MoneyDocuments::class);
        $deposit = app(Policy::class)->isRuleApproved(8);

        return [
            'subject' => "You're booked! ".($r->vehicle?->title() ?? $r->vehicleClass->name).' · '.$r->pickup_at->format('M j').'–'.$r->return_at->format($r->pickup_at->month === $r->return_at->month ? 'j' : 'M j'),
            'preheader' => 'Pickup '.$r->pickup_at->format('D, M j \a\t g:i A').". Bring your license and the card you booked with. Booking {$r->number}.",
            'number' => $r->number, 'eyebrow' => 'Booking confirmed',
            'title' => 'See you on '.$r->pickup_at->format('l').', '.($r->customer->first_name ?? 'friend').'!',
            'intro' => 'Your '.($r->vehicle?->title() ?? $r->vehicleClass->name.' (or similar)')." is reserved. Booking {$r->number} is confirmed; everything you need is below and in the attached PDFs.",
            'rows' => [
                ['Pickup', $r->pickup_at->format('D, M j · g:i A')],
                ['Return', $r->return_at->format('D, M j · g:i A')],
                ['Where', $this->place($r)],
                ['Drivers', $r->drivers->map(fn ($d) => trim($d->first_name.' '.$d->last_name))->implode(', ') ?: '—'],
                ['Extras', $r->addons->map(fn ($a) => ($a->addon->name ?? 'Extra').' × '.$a->quantity)->implode(', ') ?: 'None'],
                ['Rental total', Money::format($r->total_cents)],
                ...($payment ? [['Paid', Money::format($payment->captured_cents).' · '.($payment->cardLabel() ?? 'card'), null, 'green']] : []),
                ...($r->balance_cents > 0 ? [['Balance due before pickup', Money::format($r->balance_cents)]] : []),
                ['Deposit hold at pickup', $deposit && $r->deposit_cents > 0 ? Money::format($r->deposit_cents) : ($deposit ? 'None' : 'Set by our team'), $deposit ? null : 'Needs client approval'],
            ],
            'note' => $payment === null && $r->balance_cents > 0 ? 'Pay the balance online any time with Manage your booking, or at the counter when you pick up.' : null,
            'bulletsTitle' => 'Bring to pickup',
            'bullets' => ["Driver's license for every driver", 'The card you booked with', 'Proof of your own car insurance'],
            'button' => ['Manage booking', app(BookingAccess::class)->link($r)], 'aside' => 'or call '.config('site.phone'),
            'closing' => 'View your booking: '.URL::temporarySignedRoute('book.confirmation', now()->addDays(90), ['reservation' => $r->public_id]),
            'documents' => [$docs->ensure(DocumentType::Confirmation, $r), $payment !== null ? $docs->ensure(DocumentType::Receipt, $payment) : null],
        ];
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $r = Reservation::with('pickupPlace')->findOrFail($this->reservationId);

        return [...parent::attachments(),
            Attachment::fromData(fn () => CalendarFile::for($r, $this->place($r)), "booking-{$r->number}.ics")->withMime('text/calendar')];
    }

    private function place(Reservation $r): string
    {
        return is_array($r->pickup_address) && ($r->pickup_address['line1'] ?? null) ? (string) $r->pickup_address['line1'] : ($r->pickupPlace->name ?? (string) config('site.address_line1'));
    }
}
