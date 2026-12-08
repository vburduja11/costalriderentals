<?php

namespace App\Domain\Settings;

/**
 * Where a setting stands with the owner. Anything but Approved shows a purple
 * label (spec rule A) wherever the value is used.
 */
enum SettingStatus: string
{
    case NeedsClientApproval = 'needs_client_approval';
    case PolicyPending = 'policy_pending';
    case PriceToBeConfirmed = 'price_to_be_confirmed';
    case NotConfigured = 'not_configured';
    case Approved = 'approved';

    public function label(): string
    {
        return match ($this) {
            self::NeedsClientApproval => 'Needs client approval',
            self::PolicyPending => 'Policy pending',
            self::PriceToBeConfirmed => 'Price to be confirmed',
            self::NotConfigured => 'Not configured',
            self::Approved => 'Approved',
        };
    }

    public function isApproved(): bool
    {
        return $this === self::Approved;
    }
}
