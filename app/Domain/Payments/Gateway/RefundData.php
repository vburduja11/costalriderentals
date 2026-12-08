<?php

namespace App\Domain\Payments\Gateway;

use App\Enums\RefundStatus;

/** What we keep from a Stripe Refund. */
final readonly class RefundData
{
    public function __construct(
        public string $id,
        public RefundStatus $status,
        public int $amountCents,
        public ?string $paymentIntentId = null,
        public ?string $failureMessage = null,
    ) {}

    public static function statusFrom(string $stripe): RefundStatus
    {
        return match ($stripe) {
            'succeeded' => RefundStatus::Succeeded,
            'failed' => RefundStatus::Failed,
            'canceled' => RefundStatus::Canceled,
            default => RefundStatus::Pending, // pending, requires_action
        };
    }
}
