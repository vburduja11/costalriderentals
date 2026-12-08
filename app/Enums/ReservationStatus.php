<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case CheckedOut = 'checked_out';
    case Returned = 'returned';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Waiting for payment',
            self::Confirmed => 'Confirmed',
            self::CheckedOut => 'Out with renter',
            self::Returned => 'Returned',
            self::Closed => 'Closed',
            self::Cancelled => 'Cancelled',
            self::NoShow => 'No-show',
        };
    }

    /** Statuses that keep a car (and its extras) busy for their dates. */
    public function holdsTheCar(): bool
    {
        return in_array($this, [self::PendingPayment, self::Confirmed, self::CheckedOut], true);
    }

    /** @return list<string> */
    public static function blockingValues(): array
    {
        return array_values(array_map(fn (self $s) => $s->value, array_filter(self::cases(), fn (self $s) => $s->holdsTheCar())));
    }
}
