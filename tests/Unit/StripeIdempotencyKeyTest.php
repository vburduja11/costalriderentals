<?php

use App\Domain\Payments\Gateway\StripePaymentGateway;

it('keeps a retry of the same request on the same Stripe idempotency key', function () {
    $params = ['email' => 'pat@example.com', 'name' => 'Pat Sample'];

    expect(StripePaymentGateway::scopedKey('customer:10', $params))
        ->toBe(StripePaymentGateway::scopedKey('customer:10', $params))
        ->toStartWith('customer:10:');
});

it('gives a different request under a reused id its own key, so Stripe never refuses it', function () {
    // Customer #10 in the dev database is not customer #10 in the QA database, yet both use one Stripe test account.
    $dev = StripePaymentGateway::scopedKey('customer:10', ['email' => 'pat@example.com', 'name' => 'Pat Sample']);
    $qa = StripePaymentGateway::scopedKey('customer:10', ['email' => 'riley@example.com', 'name' => 'Riley Counter']);

    expect($dev)->not->toBe($qa)
        ->and(strlen($dev))->toBeLessThanOrEqual(255); // Stripe's limit
});
