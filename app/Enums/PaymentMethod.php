<?php

namespace App\Enums;

/** How a payment was made: by card through Stripe, or in cash at the counter (rule 12, owner turns it on). */
enum PaymentMethod: string
{
    case Card = 'card';
    case Cash = 'cash';

    public function label(): string
    {
        return match ($this) {
            self::Card => 'Card',
            self::Cash => 'Cash',
        };
    }
}
