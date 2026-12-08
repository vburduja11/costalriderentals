<?php

use App\Enums\StaffPermission as P;
use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Role;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('creates the three staff roles', function () {
    expect(Role::pluck('name')->sort()->values()->all())
        ->toBe(['counter_staff', 'manager', 'owner']);
});

// Role matrix from spec page I4. Counter staff deposits/refunds is
// "Needs client approval", so it stays off until the owner decides.
dataset('matrix', [
    'bookings' => [P::ManageBookings,          true,  true,  true],
    'approve drivers' => [P::ApproveDrivers,          true,  true,  true],
    'take payments' => [P::TakePayments,            true,  true,  true],
    'deposits and refunds' => [P::ManageDepositsAndRefunds, true, true,  false],
    'view fleet' => [P::ViewFleet,               true,  true,  true],
    'manage fleet' => [P::ManageFleet,             true,  true,  false],
    'reports' => [P::ViewReports,             true,  true,  false],
    'edit business rules' => [P::EditBusinessRules,       true,  true,  false],
    'approve business rules' => [P::ApproveBusinessRules,   true,  false, false],
    'manage staff' => [P::ManageStaff,             true,  false, false],
    'activity log' => [P::ViewActivityLog,         true,  false, false],
]);

it('follows the role matrix', function (P $permission, bool $owner, bool $manager, bool $counter) {
    $expect = [StaffRole::Owner->value => $owner, StaffRole::Manager->value => $manager, StaffRole::CounterStaff->value => $counter];

    foreach (StaffRole::cases() as $role) {
        $user = User::factory()->withRole($role)->create();
        expect($user->can($permission->value))->toBe($expect[$role->value], "{$role->value} / {$permission->value}");
    }
})->with('matrix');

it('has a plain-words label for each role', function () {
    expect(StaffRole::CounterStaff->label())->toBe('Counter staff')
        ->and(StaffRole::Owner->label())->toBe('Owner');
});
