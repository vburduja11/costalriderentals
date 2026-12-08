<?php

namespace App\Enums;

enum BookingChangeType: string
{
    case Dates = 'dates';
    case Extend = 'extend';
    case Extras = 'extras';
    case Driver = 'driver';

    public function label(): string
    {
        return match ($this) {
            self::Dates => 'Date change',
            self::Extend => 'Extension',
            self::Extras => 'Extra equipment',
            self::Driver => 'Additional driver',
        };
    }
}
