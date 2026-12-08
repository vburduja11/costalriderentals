<?php

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\StaffRole;
use App\Filament\Pages\Settings\BusinessDetails;
use App\Filament\Pages\Settings\BusinessRules;
use App\Filament\Pages\Settings\RuleSetup;
use App\Mail\BusinessRulesList;
use App\Models\Setting;
use App\Models\User;
use App\Models\VehicleClass;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['email' => 'owner@example.com']);
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create();
    $this->counter = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
});

it('opens the settings screens for owners and managers, not counter staff', function (string $page) {
    $url = $page::getUrl();

    $this->actingAs($this->owner)->get($url)->assertOk();
    $this->actingAs($this->manager)->get($url)->assertOk();
    $this->actingAs($this->counter)->get($url)->assertForbidden();
})->with([BusinessRules::class, RuleSetup::class, BusinessDetails::class]);

it('lists every rule by group with its purple label, like Figma', function () {
    $this->actingAs($this->manager);

    Livewire::test(BusinessRules::class)
        ->assertSee('1 of 27 rules set')
        ->assertSee(['Drivers & ID', 'Money & deposits', 'Trip rules', 'Booking & extras', 'Messages'])
        ->assertSee(['Minimum driver age', 'Turnaround buffer', 'Text messages (SMS / 10DLC)'])
        ->assertSee(['Needs client approval', 'Policy pending', 'Price to be confirmed', 'Not configured'])
        ->assertSee('Decided: our staff');
});

it('sends the rule list to the owner by email', function () {
    Mail::fake();
    $this->actingAs($this->manager);

    Livewire::test(BusinessRules::class)->callAction('sendListToOwner')->assertNotified();

    Mail::assertQueued(BusinessRulesList::class, fn ($mail) => $mail->hasTo('owner@example.com'));
});

it('walks through the rules one at a time: save and next', function () {
    $this->actingAs($this->manager);

    Livewire::withQueryParams(['rule' => 1])->test(RuleSetup::class)
        ->assertSee('Rule 1 of 27')
        ->assertSee('How old must a driver be?')
        ->assertSee('Your paper agreement says 21')
        ->fillForm(['drivers' => ['min_age' => 23]])
        ->callAction('saveAndNext')
        ->assertHasNoFormErrors()
        ->assertSet('rule', 2)
        ->assertSee('Rule 2 of 27');

    expect(app(Policy::class)->value('drivers.min_age'))->toBe(23)
        ->and(app(Policy::class)->ruleStatus(1))->toBe(SettingStatus::NeedsClientApproval);
});

it('lets staff skip a rule for now', function () {
    $this->actingAs($this->manager);

    Livewire::withQueryParams(['rule' => 26])->test(RuleSetup::class)
        ->callAction('skip')
        ->assertSet('rule', 27);
});

it('takes money in dollars and stores cents', function () {
    $this->actingAs($this->owner);

    Livewire::withQueryParams(['rule' => 3])->test(RuleSetup::class)
        ->fillForm(['drivers' => ['additional_driver_fee' => '12.50', 'additional_driver_fee_per' => 'day', 'max_additional_drivers' => 2]])
        ->callAction('saveAndNext')
        ->assertHasNoFormErrors();

    expect(Setting::where('key', 'drivers.additional_driver_fee')->firstOrFail()->value)->toBe(1250);
});

it('shows validation errors on the form', function () {
    $this->actingAs($this->owner);

    Livewire::withQueryParams(['rule' => 7])->test(RuleSetup::class)
        ->fillForm(['drivers' => ['rejected_driver_refund' => 'partial', 'rejected_driver_refund_percent' => 150]])
        ->callAction('saveAndNext')
        ->assertHasFormErrors(['drivers.rejected_driver_refund_percent'])
        ->assertSet('rule', 7);
});

it('shows the Approve button only to the owner', function () {
    $this->actingAs($this->manager);
    Livewire::withQueryParams(['rule' => 1])->test(RuleSetup::class)->assertActionHidden('approve');

    $this->actingAs($this->owner);
    Livewire::withQueryParams(['rule' => 1])->test(RuleSetup::class)
        ->fillForm(['drivers' => ['min_age' => 21]])
        ->callAction('approve')
        ->assertHasNoFormErrors();

    expect(app(Policy::class)->isRuleApproved(1))->toBeTrue();
});

it('edits the business details', function () {
    $this->actingAs($this->manager);

    Livewire::test(BusinessDetails::class)
        ->assertSchemaStateSet(['business.legal_name' => 'Destiny Car Sales, Inc.'])
        ->fillForm(['business' => ['email' => 'bookings@example.com']])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(app(Policy::class)->value('business.email'))->toBe('bookings@example.com')
        ->and(app(Policy::class)->status('business.email'))->toBe(SettingStatus::Approved);
});

it('renders the purple policy label component', function (SettingStatus $status, string $text) {
    $html = view('components.policy-label', ['status' => $status])->render();

    expect($html)->toContain($text);
})->with([
    [SettingStatus::NeedsClientApproval, 'Needs client approval'],
    [SettingStatus::PolicyPending, 'Policy pending'],
    [SettingStatus::PriceToBeConfirmed, 'Price to be confirmed'],
    [SettingStatus::NotConfigured, 'Not configured'],
]);

it('shows where a rule is set when it lives on another screen, and lets the owner approve it there', function () {
    VehicleClass::factory()->create(['name' => 'Minivan', 'deposit_cents' => 25000]);
    $this->actingAs($this->owner);

    Livewire::withQueryParams(['rule' => 8])->test(RuleSetup::class)
        ->assertSee(['Fleet › Vehicle types', '1 vehicle type, each with a deposit'])
        ->callAction('approve')
        ->assertHasNoFormErrors();

    expect(app(Policy::class)->isRuleApproved(8))->toBeTrue();
});

it('lists what is missing before a managed rule can be approved', function () {
    $this->actingAs($this->owner);

    Livewire::withQueryParams(['rule' => 20])->test(RuleSetup::class)
        ->assertSee(['Settings › Business hours', 'Set the hours for Monday'])
        ->fillForm(['trip' => ['after_hours_returns' => false]])
        ->callAction('approve')
        ->assertHasFormErrors(['trip.pickup_return_hours']);
});

it('says what a ZIP code should look like, spelled ZIP', function () {
    $this->actingAs($this->manager);

    $errors = Livewire::test(BusinessDetails::class)
        ->fillForm(['business' => ['postal_code' => 'ABCDE']])
        ->call('save')
        ->errors();

    expect($errors->first('data.business.postal_code'))->toBe('Enter a 5-digit ZIP code, like 32548.');
});
