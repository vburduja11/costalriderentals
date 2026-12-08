<?php

namespace App\Domain\Refunds;

use App\Domain\Settings\Policy;
use App\Models\Reservation;
use Carbon\CarbonInterface;

/**
 * How much goes back, from rule 7 (driver not approved) and rule 23 (cancellation).
 * Null means the owner has not approved that rule yet: staff decide the amount by hand.
 */
final class RefundPolicy
{
    public function __construct(private Policy $policy) {}

    /** What the renter has paid and not had back. */
    public function refundable(Reservation $reservation): int
    {
        return max(0, $reservation->paid_cents - $reservation->refunded_cents);
    }

    public function forDriverRejected(Reservation $reservation): ?int
    {
        if (! $this->policy->isRuleApproved(7)) {
            return null;
        }
        $paid = $this->refundable($reservation);

        return match ($this->policy->value('drivers.rejected_driver_refund')) {
            'full' => $paid,
            'partial' => $this->percentOf($paid, $this->policy->value('drivers.rejected_driver_refund_percent')),
            'none' => 0,
            default => null,
        };
    }

    public function forCancellation(Reservation $reservation, CarbonInterface $at): ?int
    {
        if (! $this->policy->isRuleApproved(23)) {
            return null;
        }
        $free = $this->policy->value('booking.free_cancellation_hours');
        $late = $this->policy->value('booking.late_cancellation_refund_percent');
        if (! is_numeric($free) || ! is_numeric($late)) {
            return null;
        }
        $paid = $this->refundable($reservation);
        $hoursBefore = $at->diffInMinutes($reservation->pickup_at, false) / 60;

        return $hoursBefore >= (float) $free ? $paid : $this->percentOf($paid, $late);
    }

    private function percentOf(int $cents, mixed $percent): ?int
    {
        return is_numeric($percent) ? (int) round($cents * min(100, max(0, (float) $percent)) / 100) : null;
    }
}
