<?php

namespace App\Domain\Customers;

use App\Models\Customer;
use App\Models\Reservation;

/**
 * The renter's own car insurance is required (Florida: it is primary). Provider, policy number and
 * expiration date, valid through the return date. Checked before signing and before pickup.
 */
final class RenterInsurance
{
    public const MISSING = 'Add the renter’s insurance (provider, policy number and expiration date) before the agreement is signed or the car goes out.';

    public const EXPIRED = 'The renter’s insurance expires before the return date. Ask for a current policy.';

    /** Why this booking can't go ahead yet, or null when the insurance is on file and valid. */
    public static function problem(Reservation $reservation): ?string
    {
        $c = $reservation->customer;
        $expires = $c?->insurance_expires;
        if (! self::complete($c) || $expires === null) {
            return self::MISSING;
        }
        if ($expires->endOfDay()->lt($reservation->return_at)) {
            return self::EXPIRED;
        }

        return null;
    }

    public static function complete(?Customer $c): bool
    {
        return $c !== null && filled($c->insurance_company) && filled($c->insurance_policy_number) && $c->insurance_expires !== null;
    }
}
