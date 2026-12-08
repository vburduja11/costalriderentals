<?php

use App\Domain\Booking\TripRules;
use App\Domain\Booking\TripWindow;
use App\Models\BusinessHour;
use App\Models\Closure;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    $this->travelTo(now()->setDate(2027, 6, 1)->setTime(9, 0));
    $this->rules = app(TripRules::class);
});

function setWeekHours(): void
{
    foreach (range(0, 6) as $d) {
        BusinessHour::create($d === 0
            ? ['weekday' => 0, 'is_closed' => true]
            : ['weekday' => $d, 'is_closed' => false, 'opens_at' => '08:00', 'closes_at' => '18:00']);
    }
}

it('has nothing to say while the rules are not set', function () {
    expect($this->rules->problems(TripWindow::fromLocal('2027-06-13 22:00', '2027-06-14 03:00')))->toBe([]);
});

it('keeps trips inside the shortest and longest rental (Policy 21)', function () {
    setPolicy(['trip.min_rental_days' => 2, 'trip.max_rental_days' => 30]);

    expect($this->rules->problems(TripWindow::fromLocal('2027-06-11 10:00', '2027-06-12 10:00')))->toBe(['The shortest rental is 2 days.'])
        ->and($this->rules->problems(TripWindow::fromLocal('2027-06-11 10:00', '2027-07-12 10:00')))->toBe(['The longest rental is 30 days.'])
        ->and($this->rules->problems(TripWindow::fromLocal('2027-06-11 10:00', '2027-06-14 10:00')))->toBe([]);
});

it('only picks up and returns while we are open (Policy 20)', function () {
    setWeekHours();

    expect($this->rules->problems(TripWindow::fromLocal('2027-06-13 10:00', '2027-06-15 10:00')))->toBe(['We are closed for pickups on Sunday.'])
        ->and($this->rules->problems(TripWindow::fromLocal('2027-06-11 07:30', '2027-06-14 10:00')))->toBe(['Pickups on Friday are between 8:00 AM and 6:00 PM.'])
        ->and($this->rules->problems(TripWindow::fromLocal('2027-06-11 10:00', '2027-06-14 19:00')))->toBe(['Returns on Monday are between 8:00 AM and 6:00 PM.']);

    setPolicy(['trip.after_hours_returns' => true]);
    expect($this->rules->problems(TripWindow::fromLocal('2027-06-11 10:00', '2027-06-14 19:00')))->toBe([]);
});

it('does not pick up on closed days', function () {
    setWeekHours();
    Closure::create(['date' => '2027-07-05', 'reason' => 'Independence Day (observed)']);

    expect($this->rules->problems(TripWindow::fromLocal('2027-07-05 10:00', '2027-07-07 10:00')))
        ->toBe(['We are closed on Monday, July 5 (Independence Day (observed)).']);
});

it('does not take trips that start in the past', function () {
    expect($this->rules->problems(TripWindow::fromLocal('2027-05-30 10:00', '2027-06-03 10:00')))->toBe(['Pickup must be in the future.']);
});

it('asks for enough notice before a delivery (Policy 26)', function () {
    setPolicy(['booking.delivery_notice_hours' => 24]);

    expect($this->rules->problems(TripWindow::fromLocal('2027-06-01 20:00', '2027-06-03 20:00'), delivery: true))
        ->toBe(['Deliveries need 24 hours’ notice.'])
        ->and($this->rules->problems(TripWindow::fromLocal('2027-06-01 20:00', '2027-06-03 20:00')))->toBe([]);
});
