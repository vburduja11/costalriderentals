<?php

namespace App\Domain\Payments;

use App\Domain\Settings\Policy;
use App\Models\Reservation;

/** Rule 12: cash at the counter is on only when the owner approved "Take cash at the counter". */
final class CashPayments
{
    public function __construct(private Policy $policy) {}

    public function enabled(): bool
    {
        return $this->policy->approvedValue('money.cash_enabled') === true;
    }

    /** Paid and balance after a payment is added, changed or voided (refunds stay counted). */
    public static function rebalance(Reservation $reservation, int $paidCents): void
    {
        $reservation->fill([
            'paid_cents' => max(0, $paidCents),
            'balance_cents' => max(0, $reservation->total_cents - max(0, $paidCents) + $reservation->refunded_cents),
        ])->save();
    }
}
