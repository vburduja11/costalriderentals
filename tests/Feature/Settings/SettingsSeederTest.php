<?php

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\SettingStatus;
use App\Models\Setting;
use Database\Seeders\SettingsSeeder;

it('creates one row per setting with its rule number, label and starting status', function () {
    $this->seed(SettingsSeeder::class);

    expect(Setting::count())->toBe(count(PolicyCatalog::allSettings()));

    $minAge = Setting::where('key', 'drivers.min_age')->firstOrFail();
    expect($minAge->policy_number)->toBe(1)
        ->and($minAge->group)->toBe('drivers')
        ->and($minAge->value)->toBeNull()
        ->and($minAge->status)->toBe(SettingStatus::NeedsClientApproval);

    expect(Setting::where('key', 'drivers.id_check_method')->value('status'))->toBe(SettingStatus::Approved)
        ->and(Setting::where('key', 'messages.sms_enabled')->firstOrFail()->value)->toBeFalse();
});

it('never overwrites values or approvals when re-run', function () {
    $this->seed(SettingsSeeder::class);
    Setting::where('key', 'drivers.min_age')->update(['value' => json_encode(23), 'status' => 'approved']);

    $this->seed(SettingsSeeder::class);

    $row = Setting::where('key', 'drivers.min_age')->firstOrFail();
    expect($row->value)->toBe(23)->and($row->status)->toBe(SettingStatus::Approved);
});

it('seeds the business details from the spec (rule A)', function () {
    $this->seed(SettingsSeeder::class);

    expect(Setting::where('key', 'business.legal_name')->firstOrFail()->value)->toBe('Destiny Car Sales, Inc.')
        ->and(Setting::where('key', 'business.phone')->firstOrFail()->value)->toBe('(850) 428-4206')
        ->and(Setting::where('key', 'business.email')->firstOrFail()->status)->toBe(SettingStatus::NotConfigured);
});
