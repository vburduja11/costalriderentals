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

    /** Keep part or all of a manual-capture hold; the rest goes back to the card. */
    public function captureIntent(string $intentId, int $amountCents, string $idempotencyKey): IntentData;

    /** Send money back to the card a payment was taken from. */
    /** @param  array<string, string>  $metadata */
    public function refund(string $intentId, int $amountCents, string $idempotencyKey, array $metadata = []): RefundData;

    public function retrieveRefund(string $refundId): RefundData;
}
