<?php

use App\Domain\Booking\Actions\PlaceHold;
use App\Domain\Booking\Actions\ReleaseHold;
use App\Domain\Booking\NotAvailable;
use App\Domain\Booking\TripWindow;
use App\Enums\AddonUnitStatus;
use App\Models\Addon;
use App\Models\AddonUnit;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\SettingsSeeder;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    $this->travelTo(now()->setDate(2027, 6, 1)->setTime(9, 0));
    $this->minivan = VehicleClass::factory()->create(['name' => 'Minivan']);
    Vehicle::factory()->for($this->minivan, 'vehicleClass')->create();
    $this->trip = TripWindow::fromLocal('2027-06-11 10:00', '2027-06-14 10:00');
    $this->place = app(PlaceHold::class);
});

it('holds the last minivan for the checkout time, about 15 minutes', function () {
    $hold = $this->place->run($this->minivan, $this->trip);

    expect($hold->public_id)->toHaveLength(26)
        ->and($hold->expires_at->equalTo(now()->addMinutes(15)))->toBeTrue()
        ->and($hold->isLive())->toBeTrue();
});

it('uses the checkout hold time from settings', function () {
    setPolicy(['system.checkout_hold_minutes' => 20]);

    expect($this->place->run($this->minivan, $this->trip)->expires_at->equalTo(now()->addMinutes(20)))->toBeTrue();
});

it('says the car was just booked when the last one is held', function () {
    $this->place->run($this->minivan, $this->trip);
    $this->place->run($this->minivan, $this->trip);
})->throws(NotAvailable::class, 'Sorry, that Minivan was just booked for those dates.');

it('frees the car once the hold expires or is released', function () {
    $hold = $this->place->run($this->minivan, $this->trip);
    $this->travel(16)->minutes();
    expect($this->place->run($this->minivan, $this->trip))->toBeInstanceOf(ReservationHold::class);

    $this->travel(1)->minutes();
    $again = ReservationHold::latest('id')->first();
    app(ReleaseHold::class)->run($again);
    expect($this->place->run($this->minivan, $this->trip))->toBeInstanceOf(ReservationHold::class);
});

it('holds extras too, and refuses more than are free or allowed', function () {
    $seat = Addon::factory()->create(['name' => 'Infant car seat', 'tracks_units' => true, 'max_per_reservation' => 2]);
    AddonUnit::factory()->count(2)->for($seat)->create(['status' => AddonUnitStatus::Available]);
    Vehicle::factory()->for($this->minivan, 'vehicleClass')->create();

    $hold = $this->place->run($this->minivan, $this->trip, [$seat->id => 2]);
    expect($hold->addons)->toBe([$seat->id => 2]);

    expect(fn () => $this->place->run($this->minivan, $this->trip, [$seat->id => 1]))
        ->toThrow(NotAvailable::class, 'Only 0 Infant car seat left for those dates.');
    expect(fn () => $this->place->run($this->minivan, $this->trip, [$seat->id => 3]))
        ->toThrow(NotAvailable::class, 'You can add up to 2 Infant car seat.');
});

it('releases expired holds every minute', function () {
    $hold = $this->place->run($this->minivan, $this->trip);
    $this->travel(16)->minutes();

    $this->artisan('holds:release-expired')->assertSuccessful();

    expect($hold->fresh()->released_at)->not->toBeNull()
        ->and(collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains((string) $e->command, 'holds:release-expired') && $e->expression === '* * * * *'))
        ->toBeTrue();
});
