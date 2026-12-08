<?php

namespace App\Enums;

/** The 8 photos taken at every pickup and return (Figma "Inspection 1 — Photos"). */
enum PhotoAngle: string
{
    case Front = 'front';
    case DriverSide = 'driver_side';
    case Back = 'back';
    case PassengerSide = 'passenger_side';
    case Dashboard = 'dashboard';
    case FuelGauge = 'fuel_gauge';
    case InsideFront = 'inside_front';
    case InsideBack = 'inside_back';
    case Damage = 'damage';

    public function label(): string
    {
        return match ($this) {
            self::Front => 'Front',
            self::DriverSide => 'Driver side',
            self::Back => 'Back',
            self::PassengerSide => 'Passenger side',
            self::Dashboard => 'Dashboard (miles)',
            self::FuelGauge => 'Fuel gauge',
            self::InsideFront => 'Inside front',
            self::InsideBack => 'Inside back',
            self::Damage => 'Damage close-up',
        };
    }

    /** @return list<self> the walk-around, in order */
    public static function required(): array
    {
        return [self::Front, self::DriverSide, self::Back, self::PassengerSide, self::Dashboard, self::FuelGauge, self::InsideFront, self::InsideBack];
    }
}
