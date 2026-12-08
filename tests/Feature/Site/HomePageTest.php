<?php

use App\Domain\Settings\SettingStatus;
use App\Models\VehicleClass;

beforeEach(function () {
    $this->fleet = siteFleet();
});

it('shows the homepage with the bookable fleet and the search form', function () {
    VehicleClass::factory()->create(['name' => 'Hidden van', 'shown_online' => false]);
    VehicleClass::factory()->create(['name' => 'Retired coupe', 'is_active' => false]);

    $this->get('/')
        ->assertOk()
        ->assertSee('Find Your Perfect Coastal Ride')
        ->assertSee('Toyota Camry')
        ->assertSee('Toyota Sienna')
        ->assertSee('$79')
        ->assertSee('$129')
        ->assertSee('action="'.route('book').'"', false)
        ->assertDontSee('Hidden van')
        ->assertDontSee('Retired coupe')
        ->assertSee('"@type":"AutoRental"', false);
});

it('answers the age question from the business rule, with a Confirm label until approved', function () {
    setPolicy(['drivers.min_age' => 21], SettingStatus::NeedsClientApproval);
    $this->get('/')->assertSee('Drivers must be 21 or older.')->assertSee('Confirm');

    setPolicy(['drivers.min_age' => 23]);
    $this->get('/')->assertSee('Drivers must be 23 or older.');
});

it('never shows a policy number nobody has set', function () {
    $this->get('/')->assertSee('Minimum age to be provided by Coastal Ride.')
        ->assertSee('Mileage allowance and any excess-mileage charge to be provided by Coastal Ride.');
});

it('marks placeholder reviews and sample data', function () {
    $this->get('/')->assertSee('Placeholder review')->assertSee('Sample data');

    config(['site.show_sample_badges' => false]);
    $this->get('/')->assertDontSee('Sample data');
});

it('serves self-hosted fonts, never a font CDN', function () {
    $this->get('/')->assertDontSee('fonts.bunny.net')->assertDontSee('fonts.googleapis.com');
});

it('lists the public pages in the sitemap and keeps checkout out of search engines', function () {
    $this->get('/sitemap.xml')->assertOk()->assertSee(route('cars.show', 'minivan'))->assertSee(route('book'));
    $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /book/')->assertSee('Sitemap: '.route('sitemap'));
});
