<?php

namespace App\Enums;

enum RefundReason: string
{
    case Cancellation = 'cancellation';
    case DriverRejected = 'driver_rejected';
    case Overcharge = 'overcharge';
    case BookingChanged = 'booking_changed';
    case Goodwill = 'goodwill';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Cancellation => 'Booking cancelled',
            self::DriverRejected => 'Driver not approved',
            self::Overcharge => 'Charged too much',
            self::BookingChanged => 'Booking changed',
            self::Goodwill => 'Goodwill',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
