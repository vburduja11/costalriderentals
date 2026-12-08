<?php

namespace App\Domain\Booking;

use App\Domain\Settings\SettingStatus;

/** One line of a price quote. amountCents is null while its price is not set. */
final readonly class QuoteLine
{
    public function __construct(
        public LineKind $kind,
        public string $description,
        public ?int $amountCents,
        public bool $taxable = false,
        public SettingStatus $status = SettingStatus::Approved,
        public int|float $quantity = 1,
        public ?int $unitCents = null,
        public ?int $addonId = null,
    ) {}

    public function isSettled(): bool
    {
        return $this->amountCents !== null && $this->status->isApproved();
    }
}
