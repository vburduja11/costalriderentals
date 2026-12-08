<?php

use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\TripWindow;
use App\Enums\AddonUnitStatus;
use App\Enums\ReservationStatus;
use App\Enums\VehicleStatus;
use App\Models\Addon;
use App\Models\AddonUnit;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    $this->travelTo(now()->setDate(2027, 6, 1)->setTime(9, 0));
    $this->minivan = VehicleClass::factory()->create(['name' => 'Minivan', 'daily_rate_cents' => 12900]);
    $this->cars = Vehicle::factory()->count(2)->for($this->minivan, 'vehicleClass')->create();
    $this->trip = TripWindow::fromLocal('2027-06-11 10:00', '2027-06-14 10:00');
    $this->availability = app(AvailabilityService::class);
});

function bookMinivan(VehicleClass $class, string $pickup, string $return, array $attributes = []): Reservation
{
    return Reservation::factory()->for($class, 'vehicleClass')->create([
        'pickup_at' => $pickup, 'return_at' => $return, 'status' => ReservationStatus::Confirmed, ...$attributes,
    ]);
}

it('counts every rentable car when nothing is booked', function () {
    expect($this->availability->freeCars($this->minivan, $this->trip))->toBe(2);
});

it('subtracts bookings that overlap the trip, but not cancelled ones', function () {
    bookMinivan($this->minivan, '2027-06-10 09:00', '2027-06-12 09:00');
    bookMinivan($this->minivan, '2027-06-12 09:00', '2027-06-13 09:00', ['status' => ReservationStatus::Cancelled]);

    expect($this->availability->freeCars($this->minivan, $this->trip))->toBe(1);
});

it('keeps the turnaround buffer between rentals (Policy 22)', function () {
    bookMinivan($this->minivan, '2027-06-08 10:00', '2027-06-11 08:00');
    bookMinivan($this->minivan, '2027-06-08 10:00', '2027-06-11 08:00');

    setPolicy(['trip.turnaround_buffer_minutes' => 120]);
    expect($this->availability->freeCars($this->minivan, $this->trip))->toBe(2); // back at 8, clean by 10

    setPolicy(['trip.turnaround_buffer_minutes' => 180]);
    expect($this->availability->freeCars($this->minivan, $this->trip))->toBe(0);
});

it('leaves out cars in the shop, out of service or retired', function () {
    $this->cars[0]->blocks()->create(['starts_at' => '2027-06-12 00:00', 'ends_at' => '2027-06-13 00:00', 'reason' => 'Tires']);
    expect($this->availability->freeCars($this->minivan, $this->trip))->toBe(1);

    $this->cars[0]->blocks()->delete();
    $this->cars[0]->blocks()->create(['starts_at' => '2027-06-01 00:00', 'ends_at' => null, 'reason' => 'Oil change']);
    expect($this->availability->freeCars($this->minivan, $this->trip))->toBe(1);

    $this->cars[0]->blocks()->delete();
    $this->cars[1]->update(['status' => VehicleStatus::OutOfService]);
    expect($this->availability->freeCars($this->minivan, $this->trip))->toBe(1);

    $this->cars[0]->update(['status' => VehicleStatus::Retired]);
    expect($this->availability->freeCars($this->minivan, $this->trip))->toBe(0);
});

it('counts live checkout holds, not expired or released ones', function () {
    $hold = fn (array $a) => ReservationHold::factory()->for($this->minivan, 'vehicleClass')->create([
        'pickup_at' => '2027-06-11 10:00', 'return_at' => '2027-06-14 10:00', ...$a,
    ]);

    $hold(['expires_at' => now()->addMinutes(10)]);
    $hold(['expires_at' => now()->subMinute()]);
    $hold(['expires_at' => now()->addMinutes(10), 'released_at' => now()]);

    expect($this->availability->freeCars($this->minivan, $this->trip))->toBe(1);
});

it('checks a single car for staff assignment', function () {
    bookMinivan($this->minivan, '2027-06-10 09:00', '2027-06-12 09:00', ['vehicle_id' => $this->cars[0]->id]);

    expect($this->availability->isCarFree($this->cars[0], $this->trip))->toBeFalse()
        ->and($this->availability->isCarFree($this->cars[1], $this->trip))->toBeTrue();
});

it('counts extras booked or held on overlapping trips', function () {
    $seat = Addon::factory()->create(['tracks_units' => true]);
    AddonUnit::factory()->count(3)->for($seat)->create(['status' => AddonUnitStatus::Available]);
    AddonUnit::factory()->for($seat)->create(['status' => AddonUnitStatus::Damaged]);
    AddonUnit::factory()->for($seat)->create(['status' => AddonUnitStatus::Available, 'expires_on' => '2027-06-12']);

    $booking = bookMinivan($this->minivan, '2027-06-12 09:00', '2027-06-13 09:00');
    $booking->addons()->create(['addon_id' => $seat->id, 'quantity' => 1, 'unit_price_cents' => 0, 'total_cents' => 0]);
    expect($this->availability->freeUnits($seat, $this->trip))->toBe(2);

    ReservationHold::factory()->for($this->minivan, 'vehicleClass')->create([
        'pickup_at' => '2027-06-13 10:00', 'return_at' => '2027-06-15 10:00', 'addons' => [$seat->id => 2], 'expires_at' => now()->addMinutes(10),
    ]);
    expect($this->availability->freeUnits($seat, $this->trip))->toBe(0);
});

it('treats extras without stock as unlimited', function () {
    $service = Addon::factory()->create(['tracks_units' => false]);

    expect($this->availability->freeUnits($service, $this->trip))->toBeNull();
});
