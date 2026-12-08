<?php

namespace App\Domain\Payments;

use App\Models\Payment;

/** What the payment page needs to let Stripe.js confirm the payment. */
final readonly class PaymentSession
{
    public function __construct(
        public Payment $payment,
        public string $clientSecret,
    ) {}
}
