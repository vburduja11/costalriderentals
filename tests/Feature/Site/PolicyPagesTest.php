<?php

use App\Domain\Settings\SettingStatus;
use App\Models\Setting;

it('links the policy pages from the footer', function () {
    $this->get(route('home'))->assertOk()
        ->assertSee(route('legal.terms'), false)
        ->assertSee(route('legal.privacy'), false)
        ->assertSee(route('legal.cancellation'), false);
});

it('shows the rental rules and the full agreement terms', function () {
    $this->get(route('legal.terms'))->assertOk()
        ->assertSee('Rental Terms')
        ->assertSee('At a glance')
        ->assertSee('Prohibited use')
        ->assertSee('Credit charges')
        ->assertSee('324.021(7) and 627.736');
});

it('marks the privacy policy as draft wording that needs client approval', function () {
    $this->get(route('legal.privacy'))->assertOk()
        ->assertSee('Needs client approval')
        ->assertSee('private, encrypted storage')
        ->assertSee('Stripe');
});

it('builds the cancellation page from the cancellation settings', function () {
    Setting::query()->where('key', 'booking.free_cancellation_hours')->update(['value' => json_encode(36), 'status' => SettingStatus::Approved]);

    $this->get(route('legal.cancellation'))->assertOk()
        ->assertSee('Cancellation Policy')
        ->assertSee('36 hours');
});

it('lists the policy pages in the sitemap', function () {
    $this->get(route('sitemap'))->assertOk()->assertSee(route('legal.terms'), false);
});
