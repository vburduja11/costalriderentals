<?php

namespace App\Enums;

enum FeePer: string
{
    case Day = 'day';
    case Trip = 'trip';

    public function label(): string
    {
        return match ($this) {
            self::Day => 'Per day',
            self::Trip => 'Per trip',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
