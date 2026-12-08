<?php

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('requires multi-factor login with an authenticator app and an email code backup', function () {
    $panel = Filament::getPanel('admin');

    expect($panel->isMultiFactorAuthenticationRequired())->toBeTrue()
        ->and(collect($panel->getMultiFactorAuthenticationProviders())->map(fn ($p) => $p::class)->values()->all())
        ->toContain(AppAuthentication::class, EmailAuthentication::class);
});

it('sends staff without multi-factor set up to the set-up page', function () {
    $user = User::factory()->withRole(StaffRole::Owner)->create();

    $this->actingAs($user)->get('/admin')
        ->assertRedirect(route('filament.admin.auth.multi-factor-authentication.set-up-required'));
});

it('does not log staff in on password alone when multi-factor is set up', function () {
    $user = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate');

    $this->assertGuest();
});

it('refuses login for deactivated staff', function () {
    $user = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->inactive()->create();

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'password'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest();
});

it('stores the authenticator secret and recovery codes encrypted', function () {
    $user = User::factory()->withRole(StaffRole::Owner)->create();
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $user->saveAppAuthenticationRecoveryCodes(['recovery-code-aaaa', 'recovery-code-bbbb']);

    $raw = DB::table('users')->where('id', $user->id)->first();

    expect($raw->app_authentication_secret)->not->toContain('JBSWY3DPEHPK3PXP')
        ->and($raw->app_authentication_recovery_codes)->not->toContain('recovery-code-aaaa')
        ->and($user->fresh()->getAppAuthenticationSecret())->toBe('JBSWY3DPEHPK3PXP')
        ->and($user->fresh()->getAppAuthenticationRecoveryCodes())->toBe(['recovery-code-aaaa', 'recovery-code-bbbb']);
});

it('lets the owner reset a staff member\'s multi-factor', function () {
    $user = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    $user->toggleEmailAuthentication(true);

    $user->resetMultiFactor();

    expect($user->fresh()->getAppAuthenticationSecret())->toBeNull()
        ->and($user->fresh()->getAppAuthenticationRecoveryCodes())->toBeNull()
        ->and($user->fresh()->hasEmailAuthentication())->toBeFalse();
});

it('rate-limits admin login attempts', function () {
    $user = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create();

    foreach (range(1, 5) as $_) {
        Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'wrong-password'])
            ->call('authenticate')
            ->assertHasFormErrors(['email']);
    }

    Livewire::test(Login::class)
        ->fillForm(['email' => $user->email, 'password' => 'wrong-password'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertNotified();
});

it('can be made optional for local development only', function () {
    config(['coastal.admin_mfa_required' => false]);
    $panel = Filament::getPanel('admin');

    // Filament reads this when routes are registered, i.e. from .env at app start.
    expect($panel->isMultiFactorAuthenticationRequired())->toBeFalse();
});

it('is always required in production, whatever the setting says', function () {
    config(['coastal.admin_mfa_required' => false]);
    app()->detectEnvironment(fn () => 'production');

    expect(Filament::getPanel('admin')->isMultiFactorAuthenticationRequired())->toBeTrue();
});
