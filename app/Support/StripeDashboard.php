<?php

namespace App\Support;

/** Links into the Stripe dashboard, in test or live mode to match the secret key in use. */
final class StripeDashboard
{
    public static function base(): string
    {
        return 'https://dashboard.stripe.com'.(str_starts_with((string) config('services.stripe.secret'), 'sk_live_') ? '' : '/test');
    }

    public static function payment(?string $paymentIntentId): ?string
    {
        return $paymentIntentId ? self::base().'/payments/'.$paymentIntentId : null;
    }

    public static function refund(?string $refundId): ?string
    {
        return $refundId ? self::base().'/refunds/'.$refundId : null;
    }
}
