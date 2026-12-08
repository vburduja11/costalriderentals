<?php

namespace App\Domain\Booking;

use App\Domain\Settings\Managed\OpeningHours;
use App\Domain\Settings\Policy;
use App\Models\BusinessHour;
use App\Models\Closure;
use Carbon\CarbonImmutable;

/**
 * Checks a trip against the owner's rules: rental length (21), opening hours and
 * after-hours returns (20), closed days and delivery notice (26). A rule that is
 * not set yet is not enforced.
 */
final class TripRules
{
    public function __construct(private readonly Policy $policy) {}

    /** @return list<string> plain-words problems; empty when the trip is fine */
    public function problems(TripWindow $window, bool $delivery = false): array
    {
        if (! $window->pickupAt->isFuture()) {
            return ['Pickup must be in the future.'];
        }

        $problems = [];

        $grace = $this->policy->value('trip.late_grace_minutes');
        $days = BillableDays::for($window, is_numeric($grace) ? (int) $grace : 0);
        $min = $this->policy->value('trip.min_rental_days');
        $max = $this->policy->value('trip.max_rental_days');

        if (is_numeric($min) && $days < (int) $min) {
            $problems[] = 'The shortest rental is '.$this->days((int) $min).'.';
        }
        if (is_numeric($max) && $days > (int) $max) {
            $problems[] = 'The longest rental is '.$this->days((int) $max).'.';
        }

        if ($problem = $this->openAt($window->pickupAt, 'pickups', 'Pickups')) {
            $problems[] = $problem;
        }
        if ($this->policy->value('trip.after_hours_returns') !== true && ($problem = $this->openAt($window->returnAt, 'returns', 'Returns'))) {
            $problems[] = $problem;
        }

        $notice = $this->policy->value('booking.delivery_notice_hours');
        if ($delivery && is_numeric($notice) && $window->pickupAt->lessThan(now()->addHours((int) $notice))) {
            $problems[] = "Deliveries need {$notice} hours’ notice.";
        }

        return $problems;
    }

    private function openAt(CarbonImmutable $at, string $what, string $What): ?string
    {
        $closure = Closure::whereDate('date', $at->toDateString())->first();
        if ($closure !== null) {
            return "We are closed on {$at->format('l, F j')} ({$closure->reason}).";
        }

        $hours = BusinessHour::where('weekday', $at->dayOfWeek)->first();
        if ($hours === null) {
            return null; // hours not set yet
        }

        $day = OpeningHours::DAYS[$at->dayOfWeek];
        if ($hours->is_closed) {
            return "We are closed for {$what} on {$day}.";
        }
        if ($hours->opens_at === null || $hours->closes_at === null) {
            return null;
        }

        $time = $at->format('H:i');
        if ($time < $hours->opens_at || $time > $hours->closes_at) {
            return "{$What} on {$day} are between {$this->clock($hours->opens_at)} and {$this->clock($hours->closes_at)}.";
        }

        return null;
    }

    private function clock(string $hhmm): string
    {
        return CarbonImmutable::createFromFormat('H:i', $hhmm)?->format('g:i A') ?? $hhmm;
    }

    private function days(int $n): string
    {
        return $n.' day'.($n === 1 ? '' : 's');
    }
}
