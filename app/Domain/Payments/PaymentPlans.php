<?php

namespace App\Domain\Payments;

use App\Domain\Settings\Policy;
use App\Enums\PaymentPlan;

/** Which payment plans the owner offers online, and what each charges now (Policy 12). */
final class PaymentPlans
{
    public function __construct(private readonly Policy $policy) {}

    /** @return list<PaymentPlan> */
    public function offered(): array
    {
        $chosen = $this->policy->value('money.booking_payment_plans');
        $chosen = is_array($chosen) ? $chosen : [];

        return array_values(array_filter(
            PaymentPlan::cases(),
            fn (PaymentPlan $p) => in_array($p->value, $chosen, true) && ($p !== PaymentPlan::Part || $this->partPercent() !== null),
        ));
    }

    public function isOffered(PaymentPlan $plan): bool
    {
        return in_array($plan, $this->offered(), true);
    }

    /** Percent paid when booking on the part plan, or null while it is not set. */
    public function partPercent(): ?int
    {
        $percent = $this->policy->value('money.booking_part_percent');

        return is_numeric($percent) && $percent > 0 && $percent < 100 ? (int) $percent : null;
    }

    public function dueNowCents(PaymentPlan $plan, int $totalCents): int
    {
        if ($plan === PaymentPlan::Full) {
            return $totalCents;
        }

        return intdiv($totalCents * (int) $this->partPercent() + 50, 100);
    }
}
