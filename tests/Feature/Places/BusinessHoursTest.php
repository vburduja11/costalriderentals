<?php

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Actions\UpdateRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\StaffRole;
use App\Filament\Pages\Settings\BusinessHours;
use App\Models\BusinessHour;
use App\Models\Closure;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();
});

function weekHours(): array
{
    return collect(range(0, 6))->mapWithKeys(fn (int $d) => [$d => [
        'is_closed' => $d === 0, 'opens_at' => $d === 0 ? null : '08:00', 'closes_at' => $d === 0 ? null : '18:00',
    ]])->all();
}

it('starts with no hours set: nothing is invented', function () {
    $this->actingAs($this->manager);

    Livewire::test(BusinessHours::class)
        ->assertSee(['Monday', 'Sunday', 'Needs client approval'])
        ->assertSchemaStateSet(['days.1.opens_at' => null]);

    expect(BusinessHour::count())->toBe(0);
});

it('saves opening hours for the week', function () {
    $this->actingAs($this->manager);

    Livewire::test(BusinessHours::class)
        ->fillForm(['days' => weekHours()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(BusinessHour::where('weekday', 1)->first()?->opens_at)->toBe('08:00')
        ->and(BusinessHour::where('weekday', 0)->first()?->is_closed)->toBeTrue();
});

it('needs a closing time after the opening time', function () {
    $this->actingAs($this->manager);
    $days = weekHours();
    $days[2]['closes_at'] = '07:00';

    Livewire::test(BusinessHours::class)
        ->fillForm(['days' => $days])
        ->call('save')
        ->assertHasFormErrors(['days.2.closes_at']);
});

it('adds and removes a closure day', function () {
    $this->actingAs($this->manager);

    Livewire::test(BusinessHours::class)
        ->callAction('addClosure', ['date' => '2026-12-25', 'reason' => 'Christmas Day'])
        ->assertHasNoActionErrors();

    $closure = Closure::firstOrFail();
    expect($closure->reason)->toBe('Christmas Day');

    Livewire::test(BusinessHours::class)->callAction('removeClosure', arguments: ['closure' => $closure->id]);
    expect(Closure::count())->toBe(0);
});

it('approves rule 20 only once the hours are set, and changes send it back', function () {
    app(UpdateRule::class)->run($this->manager, 20, ['trip.after_hours_returns' => false]);
    expect(fn () => app(ApproveRule::class)->run($this->owner, 20))->toThrow(ValidationException::class);

    $this->actingAs($this->manager);
    Livewire::test(BusinessHours::class)->fillForm(['days' => weekHours()])->call('save');

    app(ApproveRule::class)->run($this->owner, 20);
    expect(app(Policy::class)->isRuleApproved(20))->toBeTrue();

    $days = weekHours();
    $days[6]['closes_at'] = '17:00';
    Livewire::test(BusinessHours::class)->fillForm(['days' => $days])->call('save');

    expect(app(Policy::class)->ruleStatus(20))->toBe(SettingStatus::NeedsClientApproval);
});
