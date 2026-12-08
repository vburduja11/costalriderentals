<?php

namespace App\Domain\Payments\Gateway;

use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;

/** What we keep from a Stripe PaymentIntent. Card details never include the full number. */
final readonly class IntentData
{
    public function __construct(
        public string $id,
        public PaymentStatus $status,
        public int $amountCents,
        public int $amountReceivedCents = 0,
        public ?string $clientSecret = null,
        public ?string $customerId = null,
        public ?string $paymentMethodId = null,
        public ?string $chargeId = null,
        public ?string $cardBrand = null,
        public ?string $cardLast4 = null,
        public ?int $cardExpMonth = null,
        public ?int $cardExpYear = null,
        public ?string $cardFunding = null,
        public ?string $failureCode = null,
        public ?string $failureMessage = null,
        public ?CarbonImmutable $captureBefore = null,
        /** @var array<string, string> */
        public array $metadata = [],
    ) {}
}
