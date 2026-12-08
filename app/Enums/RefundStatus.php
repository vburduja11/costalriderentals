<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Pending = 'pending';
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Refund due',
            self::Succeeded => 'Refunded',
            self::Failed => 'Refund failed',
            self::Canceled => 'Refund canceled',
        };
    }
}
