<?php

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/** Figma "Payments & deposits" (173:8561) at 1600 × 1120, with the demo data. */
beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    Artisan::call('zips:import');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah Tran']));
});

it('shows payments, deposits and refunds, and opens the keep-or-release review', function () {
    visit('/admin/payments')
        ->resize(1600, 1120)
        ->assertSee('Payments & deposits')
        ->assertSee('Decide: keep or release')
        ->assertSee('Refund due')
        ->assertSee('Card declined')
        ->assertSee('Lena Gray')
        ->screenshot(fullPage: true, filename: 'phase9-payments')
        ->click('All')
        ->assertSee('On hold')
        ->assertSee('Rental paid')
        ->screenshot(fullPage: true, filename: 'phase9-payments-all')
        ->click('Needs action')
        ->click('Review')
        ->assertSee('Security deposit')
        ->assertSee('Keep part or all for what is owed')
        ->screenshot(filename: 'phase9-deposit-review');
});
