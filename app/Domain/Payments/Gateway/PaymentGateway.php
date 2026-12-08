<?php

namespace App\Domain\Payments\Gateway;

/**
 * Our only door to Stripe (spec I6). StripePaymentGateway in the app,
 * FakePaymentGateway in tests.
 */
interface PaymentGateway
{
    /** The publishable key for Stripe.js. */
    public function publishableKey(): ?string;

    /** Creates the Stripe Customer, or returns the given one. */
    public function customer(?string $existingId, string $email, string $name, ?string $phone, string $idempotencyKey): string;

    public function createIntent(IntentRequest $request): IntentData;

    /** Changes the amount while the customer has not paid yet. */
    public function updateAmount(string $intentId, int $amountCents): IntentData;

    public function retrieveIntent(string $intentId): IntentData;

    public function cancelIntent(string $intentId): IntentData;
}
