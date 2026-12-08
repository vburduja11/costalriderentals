<?php

namespace App\Domain\Settings;

enum SettingType: string
{
    /** Whole cents. */
    case Money = 'money';
    case Integer = 'integer';
    /** Whole percent, 0 to 100. */
    case Percent = 'percent';
    case Boolean = 'boolean';
    case Choice = 'choice';
    case MultiChoice = 'multi_choice';
    case Text = 'text';
    /** Whole number of the definition's unit (minutes, hours or days). */
    case Duration = 'duration';
    /** The value lives on another screen (e.g. per vehicle class); this row only tracks approval. */
    case ManagedElsewhere = 'managed_elsewhere';

    public function isEditableHere(): bool
    {
        return $this !== self::ManagedElsewhere;
    }
}
