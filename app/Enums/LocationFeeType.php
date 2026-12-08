<?php

namespace App\Enums;

enum LocationFeeType: string
{
    case Free = 'free';
    case Flat = 'flat';
    case Zone = 'zone';
    case Quote = 'quote';

    public function label(): string
    {
        return match ($this) {
            self::Free => 'No charge',
            self::Flat => 'Flat fee each way',
            self::Zone => 'By zone, from our office',
            self::Quote => 'Quote by phone',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
