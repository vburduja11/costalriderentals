<?php

namespace App\Enums;

enum LicenseSide: string
{
    case Front = 'front';
    case Back = 'back';

    public function label(): string
    {
        return $this === self::Front ? 'Front of license' : 'Back of license';
    }
}
