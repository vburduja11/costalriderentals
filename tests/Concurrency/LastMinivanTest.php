<?php

use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Process;

/*
| Two customers try to book the last minivan at the same moment, from two
| separate PHP processes (spec I2 "Double-booking protection"). Each process
| pauses between checking and writing, so without the row lock both would win.
*/
it('lets exactly one of two simultaneous customers hold the last minivan', function () {
    $this->seed(SettingsSeeder::class);
    $minivan = VehicleClass::factory()->create(['name' => 'Minivan']);
    Vehicle::factory()->for($minivan, 'vehicleClass')->create();

    $env = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'mysql',
        'DB_DATABASE' => config('database.connections.mysql.database'),
        'CRR_TEST_PAUSE_MS' => '700',
    ];
    $command = ['php', base_path('tests/Support/place-hold.php'), (string) $minivan->id, now()->addDays(10)->setTime(10, 0)->toDateTimeString(), now()->addDays(13)->setTime(10, 0)->toDateTimeString()];

    $first = Process::env($env)->timeout(60)->start($command);
    $second = Process::env($env)->timeout(60)->start($command);
    $results = collect([$first->wait(), $second->wait()])->map(fn ($r) => trim($r->output()).trim($r->errorOutput()));

    expect($results->filter(fn ($o) => str_starts_with($o, 'HELD'))->count())->toBe(1, $results->implode(' | '))
        ->and($results->filter(fn ($o) => $o === 'FULL')->count())->toBe(1, $results->implode(' | '))
        ->and(ReservationHold::count())->toBe(1);
});
