<?php

namespace App\Domain\Deposits;

use App\Domain\Settings\Policy;
use App\Models\Reservation;

/**
 * Business rules 8–11 as the deposit code needs them. Anything the owner has not approved
 * comes back null, so nothing happens automatically on a value nobody agreed to.
 */
final class DepositRules
{
    public function __construct(private Policy $policy) {}

    /** The hold for this booking: the amount shown when it was booked, else the vehicle type's current one. */
    public function amountFor(Reservation $reservation): ?int
    {
        if ($reservation->deposit_cents > 0) {
            return $reservation->deposit_cents;
        }
        $current = $reservation->vehicleClass->deposit_cents;

        return $current !== null && $current > 0 ? $current : null;
    }

    public function amountsApproved(): bool
    {
        return $this->policy->isRuleApproved(8);
    }

    /** Rule 9: 'at_booking' or 'at_pickup', or null while not approved. */
    public function timing(): ?string
    {
        $v = $this->policy->isRuleApproved(9) ? $this->policy->value('money.deposit_timing') : null;

        return is_string($v) ? $v : null;
    }

    /** Rule 9 and rule 8 both approved, with this timing: place the hold without staff pressing a button. */
    public function placeAutomatically(string $when): bool
    {
        return $this->amountsApproved() && $this->timing() === $when;
    }

    /** Rule 10: 'renew_hold', 'charge_and_refund' or 'no_deposit', or null while not approved. */
    public function longRental(): ?string
    {
        $v = $this->policy->isRuleApproved(10) ? $this->policy->value('money.long_rental_deposit') : null;

        return is_string($v) ? $v : null;
    }

    /** Rule 11: hours after a clean return, or null while not approved. */
    public function releaseAfterHours(): ?int
    {
        $v = $this->policy->isRuleApproved(11) ? $this->policy->value('money.deposit_release_hours') : null;

        return is_numeric($v) ? (int) $v : null;
    }

    /**
     * Rule numbers 8–11 that still need the owner.
     *
     * @return list<int>
     */
    public function unapproved(): array
    {
        return array_values(array_filter([8, 9, 10, 11], fn (int $n) => ! $this->policy->isRuleApproved($n)));
    }
}
