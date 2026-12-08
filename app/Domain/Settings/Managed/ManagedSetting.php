<?php

namespace App\Domain\Settings\Managed;

/**
 * A rule value that lives on its own screen (deposits per vehicle type, extras
 * prices, delivery fees, opening hours). The settings row only tracks approval;
 * approving stores a snapshot of what the owner saw.
 */
interface ManagedSetting
{
    /** Where staff set it, e.g. "Fleet › Vehicle types". */
    public function screen(): string;

    public function url(): string;

    /** @return list<string> what is still missing; empty when it can be approved */
    public function missing(): array;

    /** Plain words for the rule-setup screen, e.g. "3 vehicle types, 1 without a deposit". */
    public function summary(): string;

    /** The values the owner approves, kept on the setting. */
    public function snapshot(): mixed;
}
