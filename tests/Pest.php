<?php

use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use App\Models\ZipCode;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature and Browser tests boot Laravel and run against the MySQL test
| database (coastal_ride_testing), never SQLite: row locks, JSON columns and
| date maths must behave like production (spec I9).
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

pest()->extend(TestCase::class)->in('Unit');

// The two-process race test commits real rows, so it truncates instead of rolling back.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');

/**
 * Set policy values directly, as if the owner had decided them.
 *
 * @param  array<string, mixed>  $values  setting key => value (money in cents)
 */
function setPolicy(array $values, SettingStatus $status = SettingStatus::Approved): void
{
    foreach ($values as $key => $value) {
        Setting::where('key', $key)->firstOrFail()->update(['value' => $value, 'status' => $status]);
    }
}

/** Florida ZIP centres used by booking tests (from the Census file). */
function seedTestZips(): void
{
    foreach ([
        ['32548', 'Fort Walton Beach', 30.413213, -86.589259],
        ['32541', 'Destin', 30.395159, -86.478784],
        ['32566', 'Navarre', 30.425302, -86.892346],
        ['32580', 'Valparaiso', 30.506542, -86.51469],
        ['33101', 'Miami', 25.7743, -80.1937],
    ] as [$zip, $city, $lat, $lng]) {
        ZipCode::updateOrCreate(['zip' => $zip], ['city' => $city, 'latitude' => $lat, 'longitude' => $lng]);
    }
}
