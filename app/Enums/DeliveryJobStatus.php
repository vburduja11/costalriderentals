<?php

namespace App\Enums;

enum DeliveryJobStatus: string
{
    case ToDo = 'to_do';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::ToDo => 'To do',
            self::Done => 'Done',
            self::Cancelled => 'Cancelled',
        };
    }
}
