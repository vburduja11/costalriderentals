<?php

use App\Domain\Agreements\DefaultTerms;
use App\Domain\Settings\Policy;
use App\Domain\Settings\PolicyCatalog;
use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
});

it('needs an owner login', function () {
    $this->artisan('demo:approve-all')->expectsOutputToContain('No owner login found')->assertFailed();
});

it('lists the rules still without answers instead of approving them', function () {
    User::factory()->withRole(StaffRole::Owner)->create();

    $this->artisan('demo:approve-all')->expectsOutputToContain('Still open')->assertSuccessful();
    expect(app(Policy::class)->isRuleApproved(1))->toBeFalse();
});

it('approves every rule and the agreement terms for the demo once the sample answers are in', function () {
    User::factory()->withRole(StaffRole::Owner)->create(['name' => 'Sample Owner']);
    $this->seed(DemoSeeder::class); // calls demo:approve-all itself because an owner exists

    $policy = app(Policy::class);
    $open = array_filter(array_keys(PolicyCatalog::rules()), fn (int $n) => ! $policy->isRuleApproved($n));

    expect($open)->toBe([])
        ->and(DefaultTerms::ensureActive()->isApproved())->toBeTrue();
});

it('never runs in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('demo:approve-all')->expectsOutputToContain('never runs in production')->assertFailed();
});
