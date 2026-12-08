<?php

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/** Figma "14 — Reports" (174:9384, 180:9915) at 1600 wide, with the demo data. */
beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    Artisan::call('zips:import');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah Tran']));
});

it('shows the overview and every car, switching the time range', function () {
    visit('/admin/reports')->resize(1600, 1120)
        ->assertSee('How the business is doing')
        ->assertSee('Money in by week')
        ->assertSee('Most popular')
        ->screenshot(fullPage: true, filename: 'phase12-1-reports')
        ->click('See every car')
        ->assertSee('How every car is doing')
        ->assertSee('Left after costs')
        ->screenshot(fullPage: true, filename: 'phase12-2-every-car')
        ->click('Week')
        ->assertSee('of 7 days');
});
