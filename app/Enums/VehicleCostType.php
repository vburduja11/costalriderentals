<?php

namespace App\Enums;

enum VehicleCostType: string
{
    case Service = 'service';
    case Repair = 'repair';
    case Tires = 'tires';
    case Insurance = 'insurance';
    case Registration = 'registration';
    case Cleaning = 'cleaning';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Service => 'Service',
            self::Repair => 'Repair',
            self::Tires => 'Tires',
            self::Insurance => 'Insurance',
            self::Registration => 'Registration',
            self::Cleaning => 'Cleaning',
            self::Other => 'Other',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
