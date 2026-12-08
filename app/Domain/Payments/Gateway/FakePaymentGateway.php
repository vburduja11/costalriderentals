<?php

namespace App\Domain\Payments\Gateway;

use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/** In-memory Stripe for tests (spec I9). Idempotency keys behave like Stripe's. */
final class FakePaymentGateway implements PaymentGateway
{
    /** @var array<string, IntentData> */
    public array $intents = [];

    /** @var array<string, RefundData> */
    public array $refunds = [];

    /** @var array<string, IntentRequest> what each intent was created with */
    public array $requests = [];

    /** Test switch: the next off-session confirmation is declined. */
    public bool $declineNextSavedCard = false;

    /** @var array<string, string> idempotency key => object id */
    private array $keys = [];

    public int $customersCreated = 0;

    /** Test switch: Stripe answers every create call with this error (a Stripe outage or a bad request). */
    public ?string $failCreates = null;

    public function publishableKey(): string
    {
        return 'pk_test_fake';
    }

    public function customer(?string $existingId, string $email, string $name, ?string $phone, string $idempotencyKey): string
    {
        if ($existingId !== null) {
            return $existingId;
        }
        if ($this->failCreates !== null) {
            throw new PaymentGatewayException($this->failCreates, 400);
        }
        if (! isset($this->keys[$idempotencyKey])) {
            $this->customersCreated++;
            $this->keys[$idempotencyKey] = 'cus_fake_'.Str::random(10);
        }

        return $this->keys[$idempotencyKey];
    }

    public function createIntent(IntentRequest $request): IntentData
    {
        if ($this->failCreates !== null) {
            throw new PaymentGatewayException($this->failCreates, 400);
        }
        if (isset($this->keys[$request->idempotencyKey])) {
            return $this->intents[$this->keys[$request->idempotencyKey]];
        }
        $id = 'pi_fake_'.Str::random(14);
        $this->keys[$request->idempotencyKey] = $id;
        $this->requests[$id] = $request;

        $this->intents[$id] = new IntentData(
            id: $id,
            status: PaymentStatus::RequiresPaymentMethod,
            amountCents: $request->amountCents,
            clientSecret: "{$id}_secret_fake",
            customerId: $request->customerId,
            metadata: $request->metadata,
        );
        if ($request->paymentMethodId !== null) {
            if ($this->declineNextSavedCard) {
                $this->declineNextSavedCard = false;

                return $this->decline($id);
            }
            $paid = $this->pay($id);
            if ($request->manualCapture) {
                return $this->intents[$id] = new IntentData(...[...get_object_vars($paid),
                    'status' => PaymentStatus::RequiresCapture, 'amountReceivedCents' => 0,
                    'captureBefore' => CarbonImmutable::now()->addDays(7)]);
            }

            return $paid;
        }

        return $this->intents[$id];
    }

    public function captureIntent(string $intentId, int $amountCents, string $idempotencyKey): IntentData
    {
        $i = $this->get($intentId);
        if (isset($this->keys[$idempotencyKey])) {
            return $i;
        }
        if ($i->status !== PaymentStatus::RequiresCapture || $amountCents > $i->amountCents) {
            throw new PaymentGatewayException('This PaymentIntent could not be captured.');
        }
        $this->keys[$idempotencyKey] = $intentId;

        return $this->intents[$intentId] = new IntentData(...[...get_object_vars($i),
            'status' => PaymentStatus::Succeeded, 'amountReceivedCents' => $amountCents]);
    }

    public function refund(string $intentId, int $amountCents, string $idempotencyKey, array $metadata = []): RefundData
    {
        if (isset($this->keys[$idempotencyKey])) {
            return $this->refunds[$this->keys[$idempotencyKey]];
        }
        $i = $this->get($intentId);
        $already = array_sum(array_map(fn (RefundData $r) => $r->paymentIntentId === $intentId && $r->status !== RefundStatus::Failed ? $r->amountCents : 0, $this->refunds));
        if ($i->status !== PaymentStatus::Succeeded || $amountCents + $already > $i->amountReceivedCents) {
            throw new PaymentGatewayException('Refund amount is greater than what is left on the charge.');
        }
        $id = 're_fake_'.Str::random(12);
        $this->keys[$idempotencyKey] = $id;

        return $this->refunds[$id] = new RefundData($id, RefundStatus::Succeeded, $amountCents, $intentId);
    }

    public function retrieveRefund(string $refundId): RefundData
    {
        return $this->refunds[$refundId] ?? throw new PaymentGatewayException("No such refund: '{$refundId}'");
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
        // Like Stripe: a hold (requires_capture) can be cancelled, which releases it.
        if (in_array($i->status, [PaymentStatus::Processing, PaymentStatus::Succeeded], true)) {
            throw new PaymentGatewayException("You cannot cancel this PaymentIntent because it has a status of {$i->status->value}.");
        }

        return $this->intents[$intentId] = new IntentData(...[...get_object_vars($i), 'status' => PaymentStatus::Canceled]);
    }

    /** Test helper: the renter enters a card for a manual-capture hold (the deposit); Stripe holds it. */
    public function authorize(string $intentId, string $last4 = '4242'): IntentData
    {
        $paid = $this->pay($intentId, $last4);

        return $this->intents[$intentId] = new IntentData(...[...get_object_vars($paid),
            'status' => PaymentStatus::RequiresCapture, 'amountReceivedCents' => 0, 'captureBefore' => now()->addDays(7)->toImmutable()]);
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
