<?php

namespace App\Enums;

enum DamageType: string
{
    case Scratch = 'scratch';
    case Dent = 'dent';
    case Chip = 'chip';
    case Crack = 'crack';
    case Stain = 'stain';
    case Other = 'other';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
