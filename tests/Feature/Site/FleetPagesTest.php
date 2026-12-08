<?php

use App\Domain\Settings\SettingStatus;
use App\Models\VehicleClass;

beforeEach(function () {
    $this->fleet = siteFleet();
});

it('lists every bookable type on the fleet page', function () {
    $this->get('/cars')->assertOk()->assertSee('Sedan')->assertSee('Minivan')->assertSee(route('book', ['class' => 'minivan']), false);
});

it('shows a type with its specs, price and the deposit rule', function () {
    $this->fleet['minivan']->update(['description' => 'Room for the whole family.', 'deposit_cents' => 25000]);
    setPolicy(['drivers.min_age' => 25], SettingStatus::NeedsClientApproval);

    $this->get('/cars/minivan')->assertOk()
        ->assertSee('Toyota Sienna')
        ->assertSee('Room for the whole family.')
        ->assertSee('8 seats')
        ->assertSee('$129')
        ->assertSee('A refundable deposit of $250.00')
        ->assertSee('Drivers must be 25 or older.');
});

it('hides types that are not shown online', function () {
    VehicleClass::factory()->create(['slug' => 'secret', 'shown_online' => false]);

    $this->get('/cars/secret')->assertNotFound();
    $this->get('/cars/nope')->assertNotFound();
});
