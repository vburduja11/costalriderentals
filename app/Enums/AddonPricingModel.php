<?php

namespace App\Enums;

enum AddonPricingModel: string
{
    case PerDay = 'per_day';
    case PerTrip = 'per_trip';

    public function label(): string
    {
        return match ($this) {
            self::PerDay => 'Per day',
            self::PerTrip => 'Per trip',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
