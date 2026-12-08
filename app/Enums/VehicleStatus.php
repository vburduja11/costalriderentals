<?php

namespace App\Enums;

enum VehicleStatus: string
{
    case Available = 'available';
    case Rented = 'rented';
    case Maintenance = 'maintenance';
    case OutOfService = 'out_of_service';
    case Retired = 'retired';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Ready to rent',
            self::Rented => 'Out with renter',
            self::Maintenance => 'In the shop',
            self::OutOfService => 'Out of service',
            self::Retired => 'Retired',
        };
    }

    /** Figma "Admin/Badge" tone: success, info, warning, danger, neutral. */
    public function tone(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Rented => 'info',
            self::Maintenance => 'warning',
            self::OutOfService => 'danger',
            self::Retired => 'neutral',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Available => 'heroicon-o-check-circle',
            self::Rented => 'heroicon-o-information-circle',
            self::Maintenance => 'heroicon-o-clock',
            self::OutOfService => 'heroicon-o-exclamation-triangle',
            self::Retired => 'heroicon-o-archive-box',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c) => [$c->value => $c->label()])->all();
    }
}
