<?php

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use PragmaRX\Google2FA\Google2FA;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('signs staff in with password plus authenticator code', function () {
    $user = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['email' => 'owner@example.com']);

    $page = visit('/admin/login')
        ->fill('[id="form.email"]', 'owner@example.com')
        ->fill('[id="form.password"]', 'password')
        ->click('button[type="submit"]')
        ->assertSee('Verify your identity')
        ->assertSee('6-digit code')
        ->screenshot(filename: 'phase0-mfa-challenge');

    $this->assertGuest();

    $code = (new Google2FA)->getCurrentOtp($user->getAppAuthenticationSecret());

    // The code box submits on its own once all 6 digits are typed.
    $page->fill('input[autocomplete="one-time-code"]', $code)
        ->assertPathIs('/admin')
        ->assertSee('Dashboard')
        ->assertNoJavaScriptErrors();
});

it('shows the branded admin to a signed-in staff member', function () {
    $user = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah Tran']);
    $this->actingAs($user);

    visit('/admin')
        ->resize(1600, 1000)
        ->assertSee('Coastal Ride')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'phase0-dashboard');
});
