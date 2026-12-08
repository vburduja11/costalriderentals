<?php

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Actions\UpdateRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\StaffRole;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->create();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->create();
    $this->counter = User::factory()->withRole(StaffRole::CounterStaff)->create();
    $this->policy = app(Policy::class);
});

it('reads a setting value and status', function () {
    expect($this->policy->value('drivers.min_age'))->toBeNull()
        ->and($this->policy->status('drivers.min_age'))->toBe(SettingStatus::NeedsClientApproval)
        ->and($this->policy->value('drivers.id_check_method'))->toBe('staff_by_hand');
});

it('refuses unknown keys instead of guessing', function () {
    $this->policy->value('drivers.does_not_exist');
})->throws(InvalidArgumentException::class);

it('sees a change straight away (cache is cleared on save)', function () {
    expect($this->policy->value('drivers.min_age'))->toBeNull();

    app(UpdateRule::class)->run($this->manager, 1, ['drivers.min_age' => 23]);

    expect(app(Policy::class)->value('drivers.min_age'))->toBe(23);
});

it('marks an edited rule as needing the owner\'s approval and records who changed it', function () {
    app(UpdateRule::class)->run($this->manager, 21, ['trip.min_rental_days' => 1, 'trip.max_rental_days' => 30]);

    $row = Setting::where('key', 'trip.max_rental_days')->firstOrFail();
    expect($row->value)->toBe(30)
        ->and($row->status)->toBe(SettingStatus::NeedsClientApproval)
        ->and($row->updated_by)->toBe($this->manager->id)
        ->and($this->policy->ruleStatus(21))->toBe(SettingStatus::NeedsClientApproval);
});

it('lets only the owner approve a rule', function () {
    app(UpdateRule::class)->run($this->manager, 1, ['drivers.min_age' => 21]);

    expect(fn () => app(ApproveRule::class)->run($this->manager, 1))->toThrow(AuthorizationException::class)
        ->and(fn () => app(ApproveRule::class)->run($this->counter, 1))->toThrow(AuthorizationException::class);

    app(ApproveRule::class)->run($this->owner, 1);

    $row = Setting::where('key', 'drivers.min_age')->firstOrFail();
    expect($row->status)->toBe(SettingStatus::Approved)
        ->and($row->approved_by)->toBe($this->owner->id)
        ->and($row->approved_at)->not->toBeNull()
        ->and($this->policy->isRuleApproved(1))->toBeTrue();
});

it('does not let counter staff edit business rules', function () {
    app(UpdateRule::class)->run($this->counter, 1, ['drivers.min_age' => 18]);
})->throws(AuthorizationException::class);

it('will not approve a rule that still has blank values', function () {
    app(ApproveRule::class)->run($this->owner, 21);
})->throws(ValidationException::class);

it('sends an approved rule back for approval when it is changed again', function () {
    app(UpdateRule::class)->run($this->owner, 1, ['drivers.min_age' => 21]);
    app(ApproveRule::class)->run($this->owner, 1);

    app(UpdateRule::class)->run($this->manager, 1, ['drivers.min_age' => 25]);

    expect($this->policy->ruleStatus(1))->toBe(SettingStatus::NeedsClientApproval);
});

it('validates values by their type', function (int $rule, array $values, string $errorKey) {
    try {
        app(UpdateRule::class)->run($this->owner, $rule, $values);
        $this->fail('Expected a validation error');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey($errorKey);
    }
})->with([
    'integer must be a whole number' => [1, ['drivers.min_age' => 'twenty'], 'drivers.min_age'],
    'integer cannot be negative' => [22, ['trip.turnaround_buffer_minutes' => -5], 'trip.turnaround_buffer_minutes'],
    'money is whole cents' => [3, ['drivers.additional_driver_fee' => 12.5], 'drivers.additional_driver_fee'],
    'percent is 0 to 100' => [7, ['drivers.rejected_driver_refund_percent' => 120], 'drivers.rejected_driver_refund_percent'],
    'choice must be one of the options' => [9, ['money.deposit_timing' => 'whenever'], 'money.deposit_timing'],
    'multi choice must be known options' => [12, ['money.payment_options' => ['card', 'bitcoin']], 'money.payment_options'],
    'boolean must be yes or no' => [2, ['drivers.under_25_surcharge_enabled' => 'maybe'], 'drivers.under_25_surcharge_enabled'],
    'key must belong to the rule' => [1, ['trip.max_rental_days' => 30], 'trip.max_rental_days'],
]);

it('cannot set values that are managed on another screen', function () {
    app(UpdateRule::class)->run($this->owner, 8, ['money.deposit_amounts' => 50000]);
})->throws(ValidationException::class);

it('logs rule changes and approvals in the activity log', function () {
    $this->actingAs($this->owner);
    app(UpdateRule::class)->run($this->owner, 1, ['drivers.min_age' => 21]);
    app(ApproveRule::class)->run($this->owner, 1);

    $setting = Setting::where('key', 'drivers.min_age')->firstOrFail();
    $logs = Activity::where('subject_type', $setting->getMorphClass())->where('subject_id', $setting->id)->get();

    expect($logs->count())->toBeGreaterThanOrEqual(2)
        ->and($logs->toJson())->toContain('approved');
});

it('counts how many of the 27 rules are set', function () {
    // Rule 5 (how IDs are checked) is already decided.
    expect($this->policy->approvedRuleCount())->toBe(1);

    app(UpdateRule::class)->run($this->owner, 1, ['drivers.min_age' => 21]);
    app(ApproveRule::class)->run($this->owner, 1);

    expect(app(Policy::class)->approvedRuleCount())->toBe(2);
});

it('falls back to the starting value for a known setting that is not seeded yet', function () {
    Setting::where('key', 'business.city')->delete();

    expect(app(Policy::class)->value('business.city'))->toBe('Fort Walton Beach');
});

it('does not approve a rule whose values live on another screen', function () {
    app(ApproveRule::class)->run($this->owner, 8);
})->throws(ValidationException::class, 'Fleet');
