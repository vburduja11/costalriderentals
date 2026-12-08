<?php

namespace App\Enums;

enum LocationType: string
{
    case Office = 'office';
    case Airport = 'airport';
    case Hotel = 'hotel';
    case Address = 'address';
    case QuoteOnly = 'quote_only';

    public function label(): string
    {
        return match ($this) {
            self::Office => 'Our office',
            self::Airport => 'Airport',
            self::Hotel => 'Hotel or resort',
            self::Address => 'Any address',
            self::QuoteOnly => 'Quote by phone',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
