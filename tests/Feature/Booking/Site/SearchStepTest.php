<?php

use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Livewire\Booking\SearchStep;
use App\Models\BusinessHour;
use App\Models\Location;
use App\Models\ReservationHold;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    $this->fleet = siteFleet();
});

function search(array $query = []): Testable
{
    return Livewire::withQueryParams(['pickup_date' => '2027-06-11', 'return_date' => '2027-06-14', ...$query])->test(SearchStep::class);
}

it('opens with dates a week out when none are given', function () {
    $this->get('/book')->assertOk()->assertSee('Find your ride for the coast');

    Livewire::test(SearchStep::class)->assertSet('pickupDate', '2027-06-08')->assertSet('returnDate', '2027-06-11');
});

it('lists every type with availability and the trip total', function () {
    search()
        ->assertSee('2 vehicles for Jun 11 – Jun 14')
        ->assertSee('Toyota Camry')
        ->assertSee('Est. $237 total · 3 days')
        ->assertSee('Est. $387 total · 3 days')
        ->assertSee('Only 1 left');
});

it('pre-selects the type chosen on the homepage', function () {
    search(['class' => 'minivan'])->assertSet('types', ['minivan'])->assertSee('1 vehicle for');
});

it('filters by passengers', function () {
    search()->set('passengers', 7)->assertSee('1 vehicle for')->assertDontSee('Toyota Camry');
});

it('explains impossible dates instead of listing cars', function () {
    search(['return_date' => '2027-06-10'])->assertSee('The return must be after the pickup.')->assertDontSee('Select');

    BusinessHour::create(['weekday' => 5, 'is_closed' => false, 'opens_at' => '08:00', 'closes_at' => '18:00']);
    search(['pickup_time' => '07:00'])->assertSee('Pickups on Friday are between 8:00 AM and 6:00 PM.');
});

it('holds the car and moves to extras', function () {
    $component = search()->call('select', $this->fleet['minivan']->id);

    $hold = ReservationHold::sole();
    $component->assertRedirect(route('book.extras', $hold));
    expect($hold->vehicle_class_id)->toBe($this->fleet['minivan']->id)
        ->and($hold->pickup_location_id)->toBe($this->fleet['office']->id)
        ->and($hold->pickup_at->format('Y-m-d H:i'))->toBe('2027-06-11 10:00')
        ->and(session('booking.holds'))->toBe([$hold->public_id]);
});

it('says so when the last car was just taken (01b)', function () {
    $page = search();
    ownedHold($this->fleet['minivan']); // someone else grabs the last minivan first

    $page->call('select', $this->fleet['minivan']->id)
        ->assertSet('selectError', 'Sorry, that Minivan was just booked for those dates.')
        ->assertSee('Not available')
        ->assertNoRedirect();
});

it('offers the next free day for a booked type', function () {
    ownedHold($this->fleet['minivan']);

    search()->assertSee('Booked for these dates')->assertSee('Next available: Jun 14')
        ->call('moveTo', '2027-06-14')
        ->assertSet('pickupDate', '2027-06-14')->assertSet('returnDate', '2027-06-17');

    setPolicy(['trip.turnaround_buffer_minutes' => 120]);
    search()->assertSee('Next available: Jun 15');
});

it('needs a ZIP for hotel delivery and prices the zone (01c)', function () {
    seedTestZips();
    $hotel = Location::factory()->create(['type' => LocationType::Hotel, 'name' => 'Hotel or resort', 'fee_type' => LocationFeeType::Zone, 'sort' => 2]);

    $page = search()->set('pickupPlaceId', $hotel->id)->assertSee('Enter the ZIP code for your pickup address.');

    $page->call('select', $this->fleet['sedan']->id)->assertHasErrors(['pickupZip', 'pickupAddress']);

    $page->set('pickupZip', '33101')->assertSee('We don’t deliver to ZIP 33101 yet.');
});

it('shows the hold-expired message from a later step', function () {
    session()->flash('booking.notice', 'Your vehicle hold expired, so we released it.');

    search()->assertSee('Your vehicle hold expired, so we released it.');
});
