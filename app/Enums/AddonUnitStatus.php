<?php

namespace App\Enums;

enum AddonUnitStatus: string
{
    case Available = 'available';
    case Cleaning = 'cleaning';
    case Damaged = 'damaged';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Cleaning => 'Being cleaned',
            self::Damaged => 'Damaged',
            self::Retired => 'Retired',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
