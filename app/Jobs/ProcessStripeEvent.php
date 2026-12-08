<?php

namespace App\Jobs;

use App\Domain\Payments\Actions\RecordPayment;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Refunds\Actions\SendRefund;
use App\Models\Refund;
use App\Models\StripeEvent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Handles one stored webhook event (spec I6). The PaymentIntent is fetched again
 * from Stripe, so we act on its current state, not on the event's old copy.
 */
class ProcessStripeEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    private const REFUND_EVENTS = ['refund.updated', 'refund.failed'];

    private const PAYMENT_INTENT_EVENTS = [
        'payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.processing',
        'payment_intent.requires_action', 'payment_intent.canceled', 'payment_intent.amount_capturable_updated',
    ];

    public function __construct(public int $eventId) {}

    public function handle(PaymentGateway $gateway, RecordPayment $record): void
    {
        $event = StripeEvent::find($this->eventId);
        if ($event === null || $event->processed_at !== null) {
            return;
        }
        $event->increment('attempts');

        try {
            if ($event->livemode !== str_starts_with((string) config('services.stripe.secret'), 'sk_live_')) {
                $event->update(['processed_at' => now(), 'last_error' => 'Ignored: live/test mode does not match our keys.']);

                return;
            }
            if (in_array($event->type, self::PAYMENT_INTENT_EVENTS, true) && ($id = $event->objectId()) !== null) {
                $record->fromIntent($gateway->retrieveIntent($id));
            }
            if (in_array($event->type, self::REFUND_EVENTS, true) && ($id = $event->objectId()) !== null
                && ($refund = Refund::where('stripe_refund_id', $id)->first()) !== null) {
                app(SendRefund::class)->apply($refund, $gateway->retrieveRefund($id));
            }
            $event->update(['processed_at' => now(), 'last_error' => null]);
        } catch (Throwable $e) {
            $event->update(['last_error' => mb_substr($e->getMessage(), 0, 1000)]);

            throw $e;
        }
    }
}
