<?php

use App\Enums\StaffRole;
use App\Models\Customer;
use App\Models\LicenseImageView;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    Artisan::call('zips:import');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah Tran']));
});

it('lists customers with drivers waiting for approval', function () {
    visit('/admin/customers')
        ->resize(1600, 1120)
        ->assertSee('2 drivers need approval before pickup')
        ->assertSee('Priya Natarajan')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase6-customers');
});

it('shows the driver check, reveals the license for 30 seconds and logs it', function () {
    $priya = Customer::where('email', 'priya.n@example.com')->firstOrFail();

    visit("/admin/customers/{$priya->id}")
        ->resize(1600, 1120)
        ->assertSee('Driver check')
        ->assertSee('License image hidden')
        ->screenshot(fullPage: true, filename: 'phase6-driver-check')
        ->click('Show for 30 sec')
        ->assertSee('Hides in')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase6-driver-check-revealed');

    expect(LicenseImageView::count())->toBe(1);
});
