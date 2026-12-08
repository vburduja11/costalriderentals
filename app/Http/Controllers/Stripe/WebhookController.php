<?php

namespace App\Http\Controllers\Stripe;

use App\Jobs\ProcessStripeEvent;
use App\Models\StripeEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * /stripe/webhook (spec I6): signature checked, event stored once in the inbox,
 * then handled by a queued job so Stripe gets its 200 straight away.
 */
class WebhookController
{
    public function __invoke(Request $request): Response
    {
        $secret = config('services.stripe.webhook_secret');
        if (! is_string($secret) || $secret === '') {
            return response('Webhook secret not set', 500);
        }

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret,
                (int) config('services.stripe.webhook_tolerance', 300),
            );
        } catch (SignatureVerificationException|UnexpectedValueException) {
            return response('Invalid signature', 400);
        }

        $stored = StripeEvent::firstOrCreate(['stripe_event_id' => $event->id], [
            'type' => $event->type,
            'api_version' => $event->api_version,
            'livemode' => (bool) $event->livemode,
            'payload' => json_decode($request->getContent(), true),
            'received_at' => now(),
        ]);

        if ($stored->wasRecentlyCreated) {
            ProcessStripeEvent::dispatch($stored->id);
        }

        return response('ok');
    }
}
