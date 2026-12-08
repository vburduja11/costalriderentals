<?php

namespace App\Domain\Booking;

/**
 * A price for one trip. Lines with a missing or unapproved price are kept, so
 * screens can show "price to be confirmed"; the quote is final only when
 * every line is priced and approved.
 */
final readonly class Quote
{
    /**
     * @param  list<QuoteLine>  $lines
     * @param  list<string>  $pending  plain words for what is still open
     */
    public function __construct(
        public int $billableDays,
        public array $lines,
        private array $pending,
    ) {}

    public function line(LineKind $kind): ?QuoteLine
    {
        foreach ($this->lines as $line) {
            if ($line->kind === $kind) {
                return $line;
            }
        }

        return null;
    }

    /** @return list<QuoteLine> */
    public function linesOf(LineKind $kind): array
    {
        return array_values(array_filter($this->lines, fn (QuoteLine $l) => $l->kind === $kind));
    }

    /** Sum of the lines that have a price. */
    public function totalCents(): int
    {
        return array_sum(array_map(fn (QuoteLine $l) => $l->amountCents ?? 0, $this->lines));
    }

    /** @return list<string> */
    public function pending(): array
    {
        return $this->pending;
    }

    public function isFinal(): bool
    {
        if ($this->pending !== []) {
            return false;
        }

        foreach ($this->lines as $line) {
            if (! $line->isSettled()) {
                return false;
            }
        }

        return true;
    }
}
