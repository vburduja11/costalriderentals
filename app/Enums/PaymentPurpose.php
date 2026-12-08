<?php

namespace App\Enums;

enum PaymentPurpose: string
{
    case Booking = 'booking';
    case Balance = 'balance';
    case Extension = 'extension';
    case AdditionalCharges = 'additional_charges';
    case DepositHold = 'deposit_hold';

    public function label(): string
    {
        return match ($this) {
            self::Booking => 'Booking payment',
            self::Balance => 'Balance',
            self::Extension => 'Extension',
            self::AdditionalCharges => 'Additional charges',
            self::DepositHold => 'Deposit hold',
        };
    }
}
