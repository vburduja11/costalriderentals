<?php

use App\Domain\Settings\Actions\ApproveSetting;
use App\Domain\Settings\Actions\UpdateSetting;
use App\Enums\StaffPermission;
use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

/*
| Role matrix (spec I4): whether counter staff may capture/release deposits and
| refund is "Needs client approval". It is a setting, not hard-coded.
*/
beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->create();
    $this->counter = User::factory()->withRole(StaffRole::CounterStaff)->create();
});

it('keeps counter staff away from deposits and refunds until the owner approves it', function () {
    $ability = StaffPermission::ManageDepositsAndRefunds->value;
    expect($this->counter->can($ability))->toBeFalse();

    app(UpdateSetting::class)->run($this->owner, 'system.counter_staff_can_refund', true);
    expect($this->counter->fresh()->can($ability))->toBeFalse(); // proposed, not approved

    app(ApproveSetting::class)->run($this->owner, 'system.counter_staff_can_refund');
    expect($this->counter->fresh()->can($ability))->toBeTrue();

    app(UpdateSetting::class)->run($this->owner, 'system.counter_staff_can_refund', false);
    app(ApproveSetting::class)->run($this->owner, 'system.counter_staff_can_refund');
    expect($this->counter->fresh()->can($ability))->toBeFalse();
});
