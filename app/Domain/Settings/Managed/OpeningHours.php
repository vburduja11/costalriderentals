<?php

namespace App\Domain\Settings\Managed;

use App\Filament\Pages\Settings\BusinessHours as BusinessHoursPage;
use App\Models\BusinessHour;

/** Policy 20: pickup and return hours for each weekday. */
final class OpeningHours implements ManagedSetting
{
    public const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public function screen(): string
    {
        return 'Settings › Business hours';
    }

    public function url(): string
    {
        return BusinessHoursPage::getUrl();
    }

    public function missing(): array
    {
        $hours = BusinessHour::all()->keyBy('weekday');
        $missing = [];

        foreach (self::DAYS as $weekday => $day) {
            $h = $hours->get($weekday);
            if ($h === null || (! $h->is_closed && ($h->opens_at === null || $h->closes_at === null))) {
                $missing[] = "Set the hours for {$day} (Settings › Business hours).";
            }
        }

        return $missing;
    }

    public function summary(): string
    {
        $missing = count($this->missing());

        return $missing ? "{$missing} of 7 days still need hours" : 'Hours set for every day';
    }

    /** @return array<array-key, mixed> */
    public function snapshot(): array
    {
        return BusinessHour::orderBy('weekday')->get()
            ->map(fn (BusinessHour $h) => $h->only(['weekday', 'opens_at', 'closes_at', 'is_closed']))->all();
    }
}
