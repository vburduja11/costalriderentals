<?php

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('creates a staff account with a role, asking for the password privately', function () {
    $this->artisan('staff:create', ['--name' => 'Riley Owens', '--email' => 'riley@example.com', '--role' => 'owner'])
        ->expectsQuestion('Password (at least 12 characters)', 'a-long-sample-password')
        ->expectsQuestion('Type the password again', 'a-long-sample-password')
        ->expectsOutputToContain('set up multi-factor')
        ->assertSuccessful();

    $user = User::where('email', 'riley@example.com')->firstOrFail();

    expect($user->hasRole(StaffRole::Owner->value))->toBeTrue()
        ->and(Hash::check('a-long-sample-password', $user->password))->toBeTrue()
        ->and($user->is_active)->toBeTrue();
});

it('rejects short or mismatched passwords and unknown roles', function () {
    $this->artisan('staff:create', ['--name' => 'A', '--email' => 'a@example.com', '--role' => 'owner'])
        ->expectsQuestion('Password (at least 12 characters)', 'short')
        ->expectsQuestion('Type the password again', 'short')
        ->assertFailed();

    $this->artisan('staff:create', ['--name' => 'A', '--email' => 'a@example.com', '--role' => 'owner'])
        ->expectsQuestion('Password (at least 12 characters)', 'a-long-sample-password')
        ->expectsQuestion('Type the password again', 'a-different-password')
        ->assertFailed();

    $this->artisan('staff:create', ['--name' => 'A', '--email' => 'a@example.com', '--role' => 'boss'])
        ->assertFailed();

    expect(User::count())->toBe(0);
});
