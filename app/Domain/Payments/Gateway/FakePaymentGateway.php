<?php

namespace App\Domain\Payments\Gateway;

use App\Enums\PaymentStatus;
use Illuminate\Support\Str;

/** In-memory Stripe for tests (spec I9). Idempotency keys behave like Stripe's. */
final class FakePaymentGateway implements PaymentGateway
{
    /** @var array<string, IntentData> */
    public array $intents = [];

    /** @var array<string, string> idempotency key => object id */
    private array $keys = [];

    public int $customersCreated = 0;

    public function publishableKey(): string
    {
        return 'pk_test_fake';
    }

    public function customer(?string $existingId, string $email, string $name, ?string $phone, string $idempotencyKey): string
    {
        if ($existingId !== null) {
            return $existingId;
        }
        if (! isset($this->keys[$idempotencyKey])) {
            $this->customersCreated++;
            $this->keys[$idempotencyKey] = 'cus_fake_'.Str::random(10);
        }

        return $this->keys[$idempotencyKey];
    }

    public function createIntent(IntentRequest $request): IntentData
    {
        if (isset($this->keys[$request->idempotencyKey])) {
            return $this->intents[$this->keys[$request->idempotencyKey]];
        }
        $id = 'pi_fake_'.Str::random(14);
        $this->keys[$request->idempotencyKey] = $id;

        return $this->intents[$id] = new IntentData(
            id: $id,
            status: PaymentStatus::RequiresPaymentMethod,
            amountCents: $request->amountCents,
            clientSecret: "{$id}_secret_fake",
            customerId: $request->customerId,
            metadata: $request->metadata,
        );
    }

    public function updateAmount(string $intentId, int $amountCents): IntentData
    {
        $i = $this->get($intentId);

        return $this->intents[$intentId] = new IntentData(...[...get_object_vars($i), 'amountCents' => $amountCents]);
    }

    public function retrieveIntent(string $intentId): IntentData
    {
        return $this->get($intentId);
    }

    public function cancelIntent(string $intentId): IntentData
    {
        $i = $this->get($intentId);
        if ($i->status->isInFlight()) {
            throw new PaymentGatewayException("You cannot cancel this PaymentIntent because it has a status of {$i->status->value}.");
        }

        return $this->intents[$intentId] = new IntentData(...[...get_object_vars($i), 'status' => PaymentStatus::Canceled]);
    }

    /** Test helper: the customer pays with a Visa test card. */
    public function pay(string $intentId, string $last4 = '4242', string $funding = 'credit'): IntentData
    {
        $i = $this->get($intentId);

        return $this->intents[$intentId] = new IntentData(...[...get_object_vars($i),
            'status' => PaymentStatus::Succeeded, 'amountReceivedCents' => $i->amountCents,
            'paymentMethodId' => 'pm_fake_card', 'chargeId' => 'ch_fake_'.Str::random(8),
            'cardBrand' => 'visa', 'cardLast4' => $last4, 'cardExpMonth' => 12, 'cardExpYear' => (int) date('Y') + 3, 'cardFunding' => $funding,
            'failureCode' => null, 'failureMessage' => null,
        ]);
    }

    /** Test helper: the bank declines. */
    public function decline(string $intentId): IntentData
    {
        $i = $this->get($intentId);

        return $this->intents[$intentId] = new IntentData(...[...get_object_vars($i),
            'status' => PaymentStatus::RequiresPaymentMethod, 'failureCode' => 'card_declined', 'failureMessage' => 'Your card was declined.',
        ]);
    }

    private function get(string $id): IntentData
    {
        return $this->intents[$id] ?? throw new PaymentGatewayException("No such payment_intent: '{$id}'");
    }
}
