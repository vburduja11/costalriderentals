<?php

namespace App\Mail;

use App\Domain\Manage\BookingAccess;
use App\Models\Reservation;
use App\Support\Money;

/** Spec I7 "Pickup reminder", the day before pickup (`reminders:pickup`). */
class PickupReminder extends CustomerEmail
{
    public function __construct(public int $reservationId) {}

    protected function details(): array
    {
        $r = Reservation::with(['customer', 'vehicleClass', 'vehicle', 'pickupPlace', 'drivers'])->findOrFail($this->reservationId);

        return [
            'subject' => 'See you '.$r->pickup_at->format('l').': pickup at '.$r->pickup_at->format('g:i A').' · #'.$r->number,
            'preheader' => 'Bring your license and the card you booked with.',
            'number' => $r->number, 'eyebrow' => 'Pickup reminder', 'title' => 'See you '.($r->pickup_at->isTomorrow() ? 'tomorrow' : $r->pickup_at->format('l')).', '.($r->customer->first_name ?? 'friend').'!',
            'intro' => 'Your '.($r->vehicle?->title() ?? $r->vehicleClass->name.' (or similar)').' is almost ready.',
            'rows' => [
                ['Pickup', $r->pickup_at->format('D, M j · g:i A')],
                ['Where', is_array($r->pickup_address) && ($r->pickup_address['line1'] ?? null) ? 'We bring it to '.$r->pickup_address['line1'] : ($r->pickupPlace->name ?? 'Our office')],
                ['Return', $r->return_at->format('D, M j · g:i A')],
                ['Drivers', $r->drivers->map(fn ($d) => trim($d->first_name.' '.$d->last_name))->implode(', ')],
                ...($r->balance_cents > 0 ? [['Still to pay', Money::format($r->balance_cents)]] : []),
            ],
            'bulletsTitle' => 'Bring to pickup',
            'bullets' => ["Driver's license for every driver", 'The card you booked with', 'Proof of your own car insurance'],
            'button' => ['Manage booking', app(BookingAccess::class)->link($r)], 'aside' => 'or call '.config('site.phone'),
        ];
    }
}
