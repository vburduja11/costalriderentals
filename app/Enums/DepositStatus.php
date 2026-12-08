<?php

namespace App\Enums;

enum DepositStatus: string
{
    case Scheduled = 'scheduled';
    case Held = 'held';
    case Renewing = 'renewing';
    case Captured = 'captured';
    case PartiallyCaptured = 'partially_captured';
    case Released = 'released';
    case Expired = 'expired';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Scheduled',
            self::Held => 'On hold',
            self::Renewing => 'Renewing',
            self::Captured => 'Kept',
            self::PartiallyCaptured => 'Part kept',
            self::Released => 'Released',
            self::Expired => 'Hold expired',
            self::Failed => 'Hold declined',
        };
    }

    /** Money is still blocked on the renter's card. */
    public function isOnCard(): bool
    {
        return in_array($this, [self::Held, self::Renewing], true);
    }

    public function isSettled(): bool
    {
        return in_array($this, [self::Captured, self::PartiallyCaptured, self::Released, self::Expired], true);
    }
}
