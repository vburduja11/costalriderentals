<?php

use App\Domain\Settings\SettingStatus;
use App\Livewire\Booking\ReviewStep;
use Livewire\Livewire;

beforeEach(function () {
    $this->fleet = siteFleet();
    $this->hold = ownedHold($this->fleet['minivan'], [
        'addons' => null,
        'details' => ['renter' => ['full_name' => 'Jordan Sample', 'dob' => '1990-04-02'], 'drivers' => [], 'consent' => true, 'age_confirmed' => true],
    ]);
});

it('asks for drivers first', function () {
    $this->hold->update(['details' => null]);

    Livewire::test(ReviewStep::class, ['hold' => $this->hold])->assertRedirect(route('book.drivers', $this->hold));
});

it('shows the trip, the total and the rental requirements with Confirm labels', function () {
    setPolicy(['trip.miles_per_day' => 200], SettingStatus::NeedsClientApproval);

    Livewire::test(ReviewStep::class, ['hold' => $this->hold])
        ->assertSee('Review your trip')
        ->assertSee('Toyota Sienna · Minivan')
        ->assertSee('Jordan Sample (primary)')
        ->assertSee('$387.00')
        ->assertSee('200 miles included per day.')
        ->assertSee('Draft · pending business & legal approval')
        ->assertSee('Not offered yet');
});

it('needs the requirements acknowledged before payment', function () {
    Livewire::test(ReviewStep::class, ['hold' => $this->hold])
        ->call('proceed')->assertHasErrors(['acknowledged'])
        ->set('acknowledged', true)->call('proceed')
        ->assertHasNoErrors()
        ->assertRedirect(route('book.payment', $this->hold));

    expect($this->hold->refresh()->details['acknowledged_at'])->not->toBeNull();
});
