<?php

namespace App\Enums;

/** Life of a rental agreement (spec I3). Signed agreements never change; a correction voids and reissues. */
enum AgreementStatus: string
{
    case ReadyToSign = 'ready_to_sign';
    case Signed = 'signed';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::ReadyToSign => 'Waiting for signature',
            self::Signed => 'Signed',
            self::Voided => 'Voided',
        };
    }
}
