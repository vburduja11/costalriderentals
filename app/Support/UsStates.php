<?php

namespace App\Support;

/** The license "issuing state" list: the 50 states and DC, plus one choice for licenses from abroad (checked by hand). */
final class UsStates
{
    public const OUTSIDE = 'Outside the U.S.';

    public const NAMES = [
        'Alabama', 'Alaska', 'Arizona', 'Arkansas', 'California', 'Colorado', 'Connecticut', 'Delaware', 'District of Columbia',
        'Florida', 'Georgia', 'Hawaii', 'Idaho', 'Illinois', 'Indiana', 'Iowa', 'Kansas', 'Kentucky', 'Louisiana', 'Maine',
        'Maryland', 'Massachusetts', 'Michigan', 'Minnesota', 'Mississippi', 'Missouri', 'Montana', 'Nebraska', 'Nevada',
        'New Hampshire', 'New Jersey', 'New Mexico', 'New York', 'North Carolina', 'North Dakota', 'Ohio', 'Oklahoma', 'Oregon',
        'Pennsylvania', 'Rhode Island', 'South Carolina', 'South Dakota', 'Tennessee', 'Texas', 'Utah', 'Vermont', 'Virginia',
        'Washington', 'West Virginia', 'Wisconsin', 'Wyoming',
    ];

    /** @return list<string> every value the dropdown can send */
    public static function values(): array
    {
        return [...self::NAMES, self::OUTSIDE];
    }

    /** @return array<string, string> value => label, for selects */
    public static function options(): array
    {
        $values = self::values();

        return array_combine($values, $values);
    }
}
