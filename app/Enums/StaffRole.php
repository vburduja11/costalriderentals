<?php

namespace App\Enums;

enum StaffRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case CounterStaff = 'counter_staff';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::CounterStaff => 'Counter staff',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
