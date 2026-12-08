<?php

namespace App\Enums;

enum InspectionType: string
{
    case Pickup = 'pickup';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Pickup => 'Pickup',
            self::Return => 'Return',
        };
    }

    /** Paper page 3 wording. */
    public function paperLabel(): string
    {
        return match ($this) {
            self::Pickup => 'Initial inspection (pickup)',
            self::Return => 'Termination inspection (return)',
        };
    }

    public function documentType(): DocumentType
    {
        return match ($this) {
            self::Pickup => DocumentType::InspectionPickup,
            self::Return => DocumentType::InspectionReturn,
        };
    }
}
