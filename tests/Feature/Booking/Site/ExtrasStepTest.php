<?php

use App\Livewire\Booking\ExtrasStep;
use Livewire\Livewire;

beforeEach(function () {
    $this->fleet = siteFleet();
    $this->hold = ownedHold($this->fleet['minivan']);
});

it('opens only for the browser that placed the hold', function () {
    $this->get(route('book.extras', $this->hold))->assertOk()->assertSee('Enhance your trip')->assertSee('Booster seat');

    session()->forget('booking.holds');
    $this->get(route('book.extras', $this->hold))->assertNotFound();
});

it('reserves an extra as soon as it is added and prices it', function () {
    Livewire::test(ExtrasStep::class, ['hold' => $this->hold])
        ->call('change', $this->fleet['booster']->id, 1)
        ->call('change', $this->fleet['booster']->id, 1)
        ->assertSee('Added × 2')
        ->assertSee('Booster seat × 2');

    expect($this->hold->refresh()->addons)->toBe([$this->fleet['booster']->id => 2]);
});

it('never promises a unit someone else is holding', function () {
    $other = ownedHold($this->fleet['sedan']);
    $other->update(['addons' => [$this->fleet['booster']->id => 2]]);
    session(['booking.holds' => [$this->hold->public_id]]);

    Livewire::test(ExtrasStep::class, ['hold' => $this->hold])
        ->assertSee('Unavailable')
        ->call('change', $this->fleet['booster']->id, 1)
        ->assertSet('qty.'.$this->fleet['booster']->id, 0)
        ->assertSee('Booster seat is not available for those dates.');
});

it('sends the customer back to step 1 when the hold has expired (01b)', function () {
    $this->travel(16)->minutes();

    Livewire::test(ExtrasStep::class, ['hold' => $this->hold])
        ->assertRedirect(route('book', ['pickup_date' => '2027-06-11', 'pickup_time' => '10:00', 'return_date' => '2027-06-14', 'return_time' => '10:00', 'class' => 'minivan']));

    expect(session('booking.notice'))->toContain('hold expired');
});

it('moves on to drivers', function () {
    Livewire::test(ExtrasStep::class, ['hold' => $this->hold])->call('continue')->assertRedirect(route('book.drivers', $this->hold));
});
