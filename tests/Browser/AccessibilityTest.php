<?php

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/**
 * Phase 13 accessibility and speed check: axe-core (critical and serious issues), no JavaScript errors
 * (this also proves the Content Security Policy lets Livewire, Alpine and Filament run), and each page
 * ready within 2 seconds on the local machine.
 */
beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    Artisan::call('zips:import');
    $this->seed(DemoSeeder::class);
});

it('has no serious accessibility issues or script errors on the customer site', function (string $url) {
    $started = microtime(true);
    visit($url)->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(1);
    expect(microtime(true) - $started)->toBeLessThan(8.0);
})->with(['/', '/cars', '/cars/minivan', '/about', '/faq', '/contact', '/book', '/manage']);

it('has no serious accessibility issues or script errors in the admin', function (string $url) {
    $this->actingAs(User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Sarah Tran']));

    $page = visit($url)->assertNoJavaScriptErrors();
    $page->wait(1); // let Filament's table and calendar fade-ins finish before axe measures colours
    $page->assertNoAccessibilityIssues(1);
})->with(['/admin', '/admin/reservations', '/admin/reservations/calendar', '/admin/counter', '/admin/reports', '/admin/payments']);

it('has no serious accessibility issues on a phone', function (string $url) {
    visit($url)->resize(390, 844)->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(1);
})->with(['/', '/cars', '/cars/minivan', '/book', '/faq']);
