<?php

use App\Enums\StaffRole;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    Artisan::call('zips:import');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Sarah Tran']));
});

it('shows the fleet as cards', function () {
    visit('/admin/fleet')
        ->resize(1600, 1000)
        ->assertSee('Ready to rent')
        ->assertSee('2024 Toyota Sienna')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase2-fleet');
});

it('shows one vehicle', function () {
    $car = Vehicle::where('unit_number', 'CRR-201')->firstOrFail();

    visit("/admin/fleet/{$car->id}")
        ->resize(1600, 1000)
        ->assertSee('Right now')
        ->assertSee('Money from this car')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase2-vehicle');
});

it('shows extras with stock for today', function () {
    visit('/admin/extras')
        ->resize(1600, 1000)
        ->assertSee('4 of 6 free today')
        ->assertSee('Additional driver')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase2-extras');
});

it('shows delivery places, zones and rules', function () {
    visit('/admin/settings/delivery')
        ->resize(1600, 1000)
        ->assertSee('Zone map')
        ->assertSee('Delivery rules')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase2-delivery');
});

it('shows business hours', function () {
    visit('/admin/settings/hours')
        ->resize(1600, 1000)
        ->assertSee('Pickup and return hours')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase2-hours');
});

it('shows taxes and fees with the demo sample values', function () {
    visit('/admin/settings/taxes')
        ->resize(1600, 1000)
        ->assertSee('Sample sales tax')
        ->assertSee('Rental surcharge')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase3-taxes');
});
