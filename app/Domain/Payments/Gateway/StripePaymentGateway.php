<?php

namespace App\Domain\Payments\Gateway;

use App\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\StripeClient;

/** stripe-php with a pinned API version (config services.stripe.api_version). */
final class StripePaymentGateway implements PaymentGateway
{
    private ?StripeClient $client = null;

    public function __construct(
        private readonly ?string $secret,
        private readonly ?string $publishable,
        private readonly string $apiVersion,
    ) {}

    public function publishableKey(): ?string
    {
        return $this->publishable;
    }

    public function customer(?string $existingId, string $email, string $name, ?string $phone, string $idempotencyKey): string
    {
        if ($existingId !== null) {
            return $existingId;
        }

        $params = array_filter(['email' => $email, 'name' => $name, 'phone' => $phone]);

        return $this->call(fn (StripeClient $s) => $s->customers->create(
            $params, ['idempotency_key' => self::scopedKey($idempotencyKey, $params)],
        ))->id;
    }

    public function createIntent(IntentRequest $request): IntentData
    {
        $params = [
            'amount' => $request->amountCents,
            'currency' => 'usd',
            'customer' => $request->customerId,
            'description' => $request->description,
            'metadata' => $request->metadata,
            // Cards only (Apple Pay and Google Pay are cards too): deposits and later charges need a saved card.
            'allowed_payment_method_types' => ['card'],
        ];
        if ($request->saveCard) {
            $params['setup_future_usage'] = 'off_session';
        }
        if ($request->manualCapture) {
            $params['capture_method'] = 'manual';
            // Holds past 7 days need extended authorization, which Stripe enables per account. Asking for
            // it on an account without it fails the whole hold ("not eligible for the requested card features").
            if (config('services.stripe.extended_authorization')) {
                $params['payment_method_options'] = ['card' => ['request_extended_authorization' => 'if_available']];
            }
        }
        if ($request->receiptEmail !== null) {
            $params['receipt_email'] = $request->receiptEmail;
        }
        if ($request->paymentMethodId !== null) {
            // A card saved at booking, used while the renter is not on the payment page.
            $params['payment_method'] = $request->paymentMethodId;
            $params['confirm'] = true;
            $params['off_session'] = true;
            unset($params['setup_future_usage']);
        }

        return $this->map($this->call(fn (StripeClient $s) => $s->paymentIntents->create($params, ['idempotency_key' => self::scopedKey($request->idempotencyKey, $params)])));
    }

    public function updateAmount(string $intentId, int $amountCents): IntentData
    {
        return $this->map($this->call(fn (StripeClient $s) => $s->paymentIntents->update($intentId, ['amount' => $amountCents])));
    }

    public function retrieveIntent(string $intentId): IntentData
    {
        return $this->map($this->call(fn (StripeClient $s) => $s->paymentIntents->retrieve($intentId, ['expand' => ['latest_charge', 'payment_method']])));
    }

    public function cancelIntent(string $intentId): IntentData
    {
        return $this->map($this->call(fn (StripeClient $s) => $s->paymentIntents->cancel($intentId)));
    }

    public function captureIntent(string $intentId, int $amountCents, string $idempotencyKey): IntentData
    {
        return $this->map($this->call(fn (StripeClient $s) => $s->paymentIntents->capture(
            $intentId, ['amount_to_capture' => $amountCents], ['idempotency_key' => self::scopedKey($idempotencyKey, [$intentId, $amountCents])],
        )));
    }

    public function refund(string $intentId, int $amountCents, string $idempotencyKey, array $metadata = []): RefundData
    {
        $params = ['payment_intent' => $intentId, 'amount' => $amountCents, 'metadata' => $metadata];

        return $this->mapRefund($this->call(fn (StripeClient $s) => $s->refunds->create(
            $params, ['idempotency_key' => self::scopedKey($idempotencyKey, $params)],
        )));
    }

    public function retrieveRefund(string $refundId): RefundData
    {
        return $this->mapRefund($this->call(fn (StripeClient $s) => $s->refunds->retrieve($refundId)));
    }

    private function mapRefund(Refund $r): RefundData
    {
        return new RefundData(
            id: $r->id,
            status: RefundData::statusFrom((string) $r->status),
            amountCents: (int) $r->amount,
            paymentIntentId: is_string($r->payment_intent) ? $r->payment_intent : ($r->payment_intent->id ?? null),
            failureMessage: is_string($r->failure_reason ?? null) ? (string) $r->failure_reason : null,
        );
    }

    /**
     * @template T
     *
     * @param  callable(StripeClient): T  $fn
     * @return T
     */
    /**
     * Our keys are built from row ids (customer:10, res:42:booking:1). Every database that shares a
     * Stripe account (dev, QA, a fresh migrate) reuses those ids for different people and amounts,
     * and Stripe refuses a key it saw with other parameters. Adding a hash of the parameters keeps
     * a retry of the same request on the same key (so it is never charged twice) and gives a
     * different request its own key.
     *
     * @param  array<mixed>  $params
     */
    public static function scopedKey(string $key, array $params): string
    {
        return $key.':'.substr(hash('sha256', (string) json_encode($params)), 0, 16);
    }

    private function call(callable $fn): mixed
    {
        try {
            return $fn($this->client());
        } catch (ApiErrorException $e) {
            throw new PaymentGatewayException($e->getMessage(), (int) $e->getHttpStatus(), $e);
        }
    }

    private function client(): StripeClient
    {
        if ($this->secret === null || $this->secret === '') {
            throw new PaymentGatewayException('Stripe is not set up (STRIPE_SECRET).');
        }

        return $this->client ??= new StripeClient(['api_key' => $this->secret, 'stripe_version' => $this->apiVersion]);
    }

    private function map(PaymentIntent $pi): IntentData
    {
        /** @var array<string, mixed> $data */
        $data = $pi->toArray();
        $get = fn (string $path) => data_get($data, $path);
        $str = fn (string $path) => is_string($v = $get($path)) ? $v : null;
        $int = fn (string $path) => is_numeric($v = $get($path)) ? (int) $v : null;

        // payment_method and latest_charge are ids, or objects when expanded (retrieveIntent).
        $card = is_array($get('payment_method.card')) ? 'payment_method.card' : 'latest_charge.payment_method_details.card';
        $captureBefore = $int('latest_charge.payment_method_details.card.capture_before');
        $metadata = $get('metadata');

        return new IntentData(
            id: $pi->id,
            status: PaymentStatus::from((string) $pi->status),
            amountCents: (int) $pi->amount,
            amountReceivedCents: (int) ($int('amount_received') ?? 0),
            clientSecret: $str('client_secret'),
            customerId: $str('customer') ?? $str('customer.id'),
            paymentMethodId: $str('payment_method') ?? $str('payment_method.id'),
            chargeId: $str('latest_charge') ?? $str('latest_charge.id'),
            cardBrand: $str("{$card}.brand"),
            cardLast4: $str("{$card}.last4"),
            cardExpMonth: $int("{$card}.exp_month"),
            cardExpYear: $int("{$card}.exp_year"),
            cardFunding: $str("{$card}.funding"),
            failureCode: $str('last_payment_error.decline_code') ?? $str('last_payment_error.code'),
            failureMessage: $str('last_payment_error.message'),
            captureBefore: $captureBefore ? CarbonImmutable::createFromTimestamp($captureBefore) : null,
            metadata: is_array($metadata) ? array_map('strval', $metadata) : [],
        );
    }
}
