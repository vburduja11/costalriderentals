<?php

use App\Domain\Settings\Policy;
use App\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    $this->actingAs(User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Sarah Tran']));
});

it('shows the business rules list', function () {
    visit('/admin/settings')
        ->resize(1600, 1000)
        ->assertSee('1 of 27 rules set')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: 'phase1-business-rules');
});

it('picks a choice card, types Other, and saves', function () {
    visit('/admin/settings/setup?rule=1')
        ->resize(1600, 1000)
        ->assertSee('How old must a driver be?')
        ->screenshot(filename: 'phase1-rule-setup')
        ->click('Other')
        ->type('input[type=number]', '22')
        ->click('Save and next')
        ->assertSee('Rule 2 of 27')
        ->assertNoJavaScriptErrors();

    expect(app(Policy::class)->value('drivers.min_age'))->toBe(22);
});

it('shows the business details form', function () {
    visit('/admin/settings/business-details')
        ->resize(1600, 1000)
        ->assertSee('Legal business name')
        ->assertNoJavaScriptErrors()
        ->screenshot(filename: 'phase1-business-details');
});
