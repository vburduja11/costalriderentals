<?php

use App\Domain\Settings\PolicyCatalog;
use App\Domain\Settings\RuleGroup;
use App\Domain\Settings\SettingStatus;
use App\Domain\Settings\SettingType;

it('lists exactly the 27 business rules, numbered 1 to 27 (admin page 9)', function () {
    expect(array_keys(PolicyCatalog::rules()))->toBe(range(1, 27));
});

it('puts the rules in the five Figma groups', function () {
    $counts = collect(PolicyCatalog::rules())->countBy(fn ($r) => $r->group->value)->all();

    expect($counts)->toBe([
        RuleGroup::Drivers->value => 7,
        RuleGroup::Money->value => 7,
        RuleGroup::Trip->value => 8,
        RuleGroup::Booking->value => 4,
        RuleGroup::Messages->value => 1,
    ]);
});

it('gives every rule a plain question, list hint and where it shows up', function () {
    foreach (PolicyCatalog::rules() as $n => $rule) {
        expect($rule->number)->toBe($n)
            ->and($rule->title)->not->toBeEmpty()
            ->and($rule->hint)->not->toBeEmpty()
            ->and($rule->question)->toEndWith('?')
            ->and($rule->showsOn)->not->toBeEmpty()
            ->and($rule->settings)->not->toBeEmpty();
    }
});

it('uses unique setting keys prefixed by their group', function () {
    $keys = collect(PolicyCatalog::allSettings())->map->key;

    expect($keys->duplicates())->toBeEmpty();

    foreach (PolicyCatalog::rules() as $rule) {
        foreach ($rule->settings as $setting) {
            expect($setting->key)->toStartWith($rule->group->value.'.')
                ->and($setting->policyNumber)->toBe($rule->number);
        }
    }
});

it('invents no values: only decided settings start with one', function () {
    foreach (PolicyCatalog::rules() as $rule) {
        foreach ($rule->settings as $setting) {
            $expected = match ($setting->key) {
                'drivers.id_check_method' => 'staff_by_hand', // Rule 5: decided, staff check by hand
                'messages.sms_enabled' => false,              // Rule 27: off at launch
                'money.cash_enabled' => false,                // Rule 12: cash is off until the owner turns it on
                default => null,
            };
            expect($setting->initialValue)->toBe($expected, $setting->key);
        }
    }
});

it('starts each rule with the label shown in Figma', function () {
    $expected = [
        5 => SettingStatus::Approved,
        7 => SettingStatus::PolicyPending, 14 => SettingStatus::PolicyPending,
        18 => SettingStatus::PolicyPending, 19 => SettingStatus::PolicyPending,
        23 => SettingStatus::PolicyPending,
        25 => SettingStatus::PriceToBeConfirmed, 26 => SettingStatus::PriceToBeConfirmed,
        27 => SettingStatus::NotConfigured,
    ];

    foreach (PolicyCatalog::rules() as $n => $rule) {
        expect($rule->initialStatus)->toBe($expected[$n] ?? SettingStatus::NeedsClientApproval, "rule {$n}");
    }
});

it('keeps the paper-form hints where the paper says something', function () {
    expect(PolicyCatalog::rule(1)->paperHint)->toContain('21')
        ->and(PolicyCatalog::rule(21)->paperHint)->toContain('1 to 30')
        ->and(PolicyCatalog::rule(15)->paperHint)->toContain('3,000');
});

it('only offers editable types that the app knows how to validate', function () {
    foreach (PolicyCatalog::allSettings() as $setting) {
        expect($setting->type)->toBeInstanceOf(SettingType::class);
        if (in_array($setting->type, [SettingType::Choice, SettingType::MultiChoice], true)) {
            expect($setting->options)->not->toBeEmpty($setting->key);
        }
    }
});
