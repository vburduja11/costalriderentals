<?php

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('lets every active staff role into the admin', function (StaffRole $role) {
    $user = User::factory()->withRole($role)->withAppMfa()->create();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeTrue();
    $this->actingAs($user)->get('/admin')->assertOk();
})->with(StaffRole::cases());

it('keeps deactivated staff out', function () {
    $user = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->inactive()->create();

    expect($user->canAccessPanel(Filament::getPanel('admin')))->toBeFalse();
    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('keeps people without a staff role out', function () {
    $user = User::factory()->withAppMfa()->create();

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('deactivates staff instead of deleting them', function () {
    $user = User::factory()->withRole(StaffRole::CounterStaff)->create();

    $user->deactivate();

    expect($user->fresh())->not->toBeNull()
        ->and($user->fresh()->is_active)->toBeFalse();
});
