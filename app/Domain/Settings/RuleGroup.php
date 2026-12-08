<?php

namespace App\Domain\Settings;

/** The five rule groups on the Figma settings screen, plus non-rule groups. */
enum RuleGroup: string
{
    case Drivers = 'drivers';
    case Money = 'money';
    case Trip = 'trip';
    case Booking = 'booking';
    case Messages = 'messages';
    case Business = 'business';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Drivers => 'Drivers & ID',
            self::Money => 'Money & deposits',
            self::Trip => 'Trip rules',
            self::Booking => 'Booking & extras',
            self::Messages => 'Messages',
            self::Business => 'Business details',
            self::System => 'System',
        };
    }

    /** Heroicon name used on the settings screens. */
    public function icon(): string
    {
        return match ($this) {
            self::Drivers => 'heroicon-o-identification',
            self::Money => 'heroicon-o-currency-dollar',
            self::Trip => 'heroicon-o-truck',
            self::Booking => 'heroicon-o-calendar-days',
            self::Messages => 'heroicon-o-envelope',
            self::Business => 'heroicon-o-building-storefront',
            self::System => 'heroicon-o-cog-6-tooth',
        };
    }

    /** @return list<self> */
    public static function ruleGroups(): array
    {
        return [self::Drivers, self::Money, self::Trip, self::Booking, self::Messages];
    }
}
