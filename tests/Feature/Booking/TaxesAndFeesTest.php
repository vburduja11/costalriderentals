<?php

use App\Domain\Settings\Actions\ApproveRule;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\FeePer;
use App\Enums\StaffRole;
use App\Filament\Pages\Settings\TaxesAndFees;
use App\Models\Fee;
use App\Models\TaxRate;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();
    $this->counter = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
});

it('starts empty, with the paper hint and nothing invented', function () {
    $this->actingAs($this->manager)->get(TaxesAndFees::getUrl())->assertOk()
        ->assertSee('Taxes and fees')
        ->assertSee('No taxes yet')
        ->assertSee('$2.00/day government surcharge');

    expect(TaxRate::count())->toBe(0)->and(Fee::count())->toBe(0);
});

it('lets counter staff read but not change taxes and fees', function () {
    $this->actingAs($this->counter);

    Livewire::test(TaxesAndFees::class)
        ->assertActionHidden('createTax')
        ->assertActionHidden('createFee');
});

it('adds a tax as a percent and a fee in dollars', function () {
    $this->actingAs($this->manager);

    Livewire::test(TaxesAndFees::class)
        ->callAction('createTax', ['name' => 'Florida sales tax', 'percent' => '6', 'applies_to' => []])
        ->assertHasNoActionErrors()
        ->callAction('createTax', ['name' => 'County surtax', 'percent' => '1.5', 'applies_to' => ['rental']])
        ->assertHasNoActionErrors()
        ->callAction('createTax', ['name' => 'Too much', 'percent' => '40'])
        ->assertHasActionErrors(['percent']);

    Livewire::test(TaxesAndFees::class)
        ->callAction('createFee', ['label' => 'Rental surcharge', 'amount_cents' => '2.00', 'per' => 'day', 'taxable' => true])
        ->assertHasNoActionErrors();

    expect(TaxRate::where('name', 'Florida sales tax')->value('rate_bps'))->toBe(600)
        ->and(TaxRate::where('name', 'County surtax')->first()?->applies_to)->toBe(['rental'])
        ->and(Fee::first())->amount_cents->toBe(200)->per->toBe(FeePer::Day)->key->toBe('rental_surcharge');
});

it('approves Policy 13 once a tax exists, and asks again after a change', function () {
    expect(fn () => app(ApproveRule::class)->run($this->owner, 13))->toThrow(ValidationException::class);

    $tax = TaxRate::create(['name' => 'Florida sales tax', 'rate_bps' => 600]);
    app(ApproveRule::class)->run($this->owner, 13);
    expect(app(Policy::class)->isRuleApproved(13))->toBeTrue();

    $tax->update(['rate_bps' => 700]);
    expect(app(Policy::class)->ruleStatus(13))->toBe(SettingStatus::NeedsClientApproval);
});
