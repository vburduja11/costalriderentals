<?php

namespace App\Enums;

enum SignatureChannel: string
{
    case IpadCounter = 'ipad_counter';
    case Online = 'online';

    public function label(): string
    {
        return match ($this) {
            self::IpadCounter => 'iPad',
            self::Online => 'Online',
        };
    }
}
