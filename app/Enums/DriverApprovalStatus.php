<?php

namespace App\Enums;

enum DriverApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case NeedsNewPhoto = 'needs_new_photo';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Needs approval',
            self::Approved => 'Approved',
            self::NeedsNewPhoto => 'New photo asked',
            self::Rejected => 'Rejected',
        };
    }

    /** Admin badge tone (crr-badge--*). */
    public function tone(): string
    {
        return match ($this) {
            self::Pending, self::NeedsNewPhoto => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Pending, self::NeedsNewPhoto => 'heroicon-o-clock',
            self::Approved => 'heroicon-o-check-circle',
            self::Rejected => 'heroicon-o-x-circle',
        };
    }
}
