<?php

namespace App\Domain\Payments;

use App\Enums\PaymentPlan;

/** Owner decision (Dec 2026): customers pay the full rental total when they book. No part payments. */
final class PaymentPlans
{
    /** @return list<PaymentPlan> */
    public function offered(): array
    {
        return [PaymentPlan::Full];
    }

    public function dueNowCents(PaymentPlan $plan, int $totalCents): int
    {
        return $totalCents;
    }
}
