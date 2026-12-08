<?php

use App\Enums\StaffRole;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

/** Spec I10 phase 11: "Staff can run a full day". Figma 175:9332, 162:4095, 166:4994, 176:9614, 154:3712 at 1600 wide. */
beforeEach(function () {
    Storage::fake('local');
    $this->seed([RolesAndPermissionsSeeder::class, SettingsSeeder::class]);
    Artisan::call('zips:import');
    $this->seed(DemoSeeder::class);
    $this->actingAs(User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah Tran']));
});

it('runs the day: dashboard, reservations, workspace, calendar and counter', function () {
    $jordan = Reservation::whereHas('customer', fn ($q) => $q->where('email', 'jordan.reyes@example.com'))->sole();

    visit('/admin')->resize(1600, 1240)
        ->assertSee('Sarah')
        ->assertSee('Jordan Reyes')
        ->assertSee('Start check-out')
        ->assertSee('Today’s schedule')
        ->assertSee('Needs you')
        ->assertSee('Alex Romero')
        ->screenshot(fullPage: true, filename: 'phase11-1-dashboard');

    visit('/admin/reservations')->resize(1600, 1330)
        ->assertSee('All reservations')
        ->assertSee('#'.$jordan->number)
        ->assertSee('Overdue')
        ->screenshot(fullPage: true, filename: 'phase11-2-list');

    visit('/admin/reservations/'.$jordan->id)->resize(1600, 1120)
        ->assertSee('Jordan Reyes')
        ->assertSee('Have Jordan sign the rental agreement')
        ->assertSee('Sign on iPad')
        ->assertSee('Car and trip')
        ->screenshot(fullPage: true, filename: 'phase11-3-workspace');

    visit('/admin/reservations/calendar')->resize(1600, 1330)
        ->assertSee('Reservation calendar')
        ->assertSee('#'.$jordan->number)
        ->screenshot(fullPage: true, filename: 'phase11-4-calendar')
        ->click('Week')
        ->assertSee('No car yet')
        ->screenshot(fullPage: true, filename: 'phase11-5-week');

    visit('/admin/counter')->resize(1194, 834)
        ->assertSee('Today at the counter')
        ->assertSee('Check out')
        ->assertSee('Check in')
        ->screenshot(fullPage: true, filename: 'phase11-6-counter');
});

it('takes a phone booking', function () {
    visit('/admin/reservations/new')->resize(1600, 1300)
        ->assertSee('New reservation')
        ->screenshot(fullPage: true, filename: 'phase11-7-new');
});
