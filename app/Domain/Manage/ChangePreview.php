<?php

namespace App\Domain\Manage;

use App\Domain\Booking\Quote;
use App\Domain\Booking\TripWindow;

/** What a change would do, shown before the renter confirms (Figma MB-03, MB-M2). */
final readonly class ChangePreview
{
    /**
     * @param  list<string>  $problems  reasons it can not be done
     * @param  list<string>  $warnings  things that change as a result
     * @param  array<int, int>  $addons  the extras the new price includes
     */
    public function __construct(
        public array $problems,
        public array $warnings,
        public int $oldTotalCents,
        public int $newTotalCents,
        public ?Quote $quote = null,
        public ?TripWindow $window = null,
        public array $addons = [],
    ) {}

    public function ok(): bool
    {
        return $this->problems === [];
    }

    /** Positive: to pay. Negative: to refund. */
    public function differenceCents(): int
    {
        return $this->newTotalCents - $this->oldTotalCents;
    }
}
