<?php

namespace App\Domain\Booking;

use Carbon\CarbonImmutable;

/**
 * Rental days, counted on the calendar in Central Time so daylight saving
 * changes never add or remove a day: one day per date passed, plus one more
 * when the return is later in the day than the pickup (after the grace period,
 * Policy 19). Fri 10:00 → Mon 10:00 is 3 days.
 */
final class BillableDays
{
    public static function for(TripWindow $window, int $graceMinutes = 0): int
    {
        $pickup = $window->pickupAt;
        $return = $window->returnAt;

        $dates = (int) CarbonImmutable::parse($pickup->toDateString(), 'UTC')
            ->diffInDays(CarbonImmutable::parse($return->toDateString(), 'UTC'));

        $pickupMinute = $pickup->hour * 60 + $pickup->minute;
        $returnMinute = $return->hour * 60 + $return->minute;

        if ($returnMinute > $pickupMinute + max(0, $graceMinutes)) {
            $dates++;
        }

        return max(1, $dates);
    }
}
