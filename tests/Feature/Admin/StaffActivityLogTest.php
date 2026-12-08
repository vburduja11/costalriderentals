<?php

use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

it('logs who changed a staff account, without sensitive values', function () {
    $owner = User::factory()->withRole(StaffRole::Owner)->create();
    $staff = User::factory()->withRole(StaffRole::CounterStaff)->create();

    $this->actingAs($owner);
    $staff->update(['name' => 'Casey Morgan', 'password' => 'new-secret-password']);
    $staff->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $staff->deactivate();

    $logs = Activity::where('subject_type', $staff->getMorphClass())->where('subject_id', $staff->id)->get();
    $json = $logs->toJson();

    expect($logs)->not->toBeEmpty()
        ->and($logs->last()->causer_id)->toBe($owner->id)
        ->and($json)->toContain('Casey Morgan')
        ->and($json)->not->toContain('new-secret-password')
        ->and($json)->not->toContain('JBSWY3DPEHPK3PXP')
        ->and($json)->not->toContain('password')
        ->and($json)->not->toContain('app_authentication');
});
