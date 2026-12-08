<?php

namespace App\Enums;

/** Mirrors the Stripe PaymentIntent status (spec I3). */
enum PaymentStatus: string
{
    case RequiresPaymentMethod = 'requires_payment_method';
    case RequiresConfirmation = 'requires_confirmation';
    case RequiresAction = 'requires_action';
    case Processing = 'processing';
    case RequiresCapture = 'requires_capture';
    case Succeeded = 'succeeded';
    case Canceled = 'canceled';

    public function label(): string
    {
        return match ($this) {
            self::RequiresPaymentMethod, self::RequiresConfirmation => 'Not paid',
            self::RequiresAction => 'Waiting for the customer',
            self::Processing => 'Processing',
            self::RequiresCapture => 'Authorized',
            self::Succeeded => 'Paid',
            self::Canceled => 'Canceled',
        };
    }

    /** Money has moved, or may still move without the customer: don't cancel the booking under it. */
    public function isInFlight(): bool
    {
        return in_array($this, [self::Processing, self::RequiresCapture, self::Succeeded], true);
    }
}
