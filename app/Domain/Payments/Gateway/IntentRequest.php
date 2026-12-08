<?php

namespace App\Domain\Payments\Gateway;

/** A new PaymentIntent. The idempotency key is built from our ids so a retry never charges twice. */
final readonly class IntentRequest
{
    /** @param  array<string, string>  $metadata */
    public function __construct(
        public int $amountCents,
        public string $customerId,
        public string $idempotencyKey,
        public string $description,
        public array $metadata,
        public bool $saveCard = true,
        public bool $manualCapture = false,
        public ?string $receiptEmail = null,
        /** A saved card: the intent is confirmed straight away, without the customer (off session). */
        public ?string $paymentMethodId = null,
    ) {}
}
