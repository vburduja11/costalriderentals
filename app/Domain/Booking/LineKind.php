<?php

namespace App\Domain\Booking;

/** Kinds of bill lines (spec I2, reservation_lines.kind). */
enum LineKind: string
{
    case Rental = 'rental';
    case Addon = 'addon';
    case Delivery = 'delivery';
    case Collection = 'collection';
    case Surcharge = 'surcharge';
    case Underage = 'underage';
    case AdditionalDriver = 'additional_driver';
    case Tax = 'tax';
    case Discount = 'discount';
    case Fuel = 'fuel';
    case Mileage = 'mileage';
    case Cleaning = 'cleaning';
    case Damage = 'damage';
    case LateReturn = 'late_return';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Rental => 'Car rental',
            self::Addon => 'Extras',
            self::Delivery => 'Delivery',
            self::Collection => 'Collection',
            self::Surcharge => 'Surcharges',
            self::Underage => 'Under-25 surcharge',
            self::AdditionalDriver => 'Additional drivers',
            self::Tax => 'Taxes',
            self::Discount => 'Discount',
            self::Fuel => 'Fuel',
            self::Mileage => 'Extra miles',
            self::Cleaning => 'Cleaning',
            self::Damage => 'Damage',
            self::LateReturn => 'Late return',
            self::Other => 'Other',
        };
    }

    /**
     * Kinds a tax can be limited to on the Taxes and fees screen.
     *
     * @return array<string, string>
     */
    public static function taxableOptions(): array
    {
        return collect([self::Rental, self::Addon, self::Delivery, self::Collection, self::Surcharge, self::Underage, self::AdditionalDriver])
            ->mapWithKeys(fn (self $k) => [$k->value => $k->label()])->all();
    }
}
