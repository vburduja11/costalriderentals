<?php

use App\Domain\Booking\BillableDays;
use App\Domain\Booking\TripWindow;

it('counts the sample trip, Fri Jun 11 to Mon Jun 14 2027, as 3 days', function () {
    expect(BillableDays::for(TripWindow::fromLocal('2027-06-11 10:00', '2027-06-14 10:00')))->toBe(3);
});

it('starts a new day once the return is later in the day than the pickup', function (string $return, int $grace, int $days) {
    expect(BillableDays::for(TripWindow::fromLocal('2027-06-11 10:00', $return), $grace))->toBe($days);
})->with([
    'one minute late, no grace' => ['2027-06-14 10:01', 0, 4],
    'inside the grace period' => ['2027-06-14 10:59', 59, 3],
    'past the grace period' => ['2027-06-14 11:00', 59, 4],
    'earlier in the day' => ['2027-06-14 08:00', 0, 3],
    'same day' => ['2027-06-11 17:00', 0, 1],
]);

it('counts calendar days in Central Time across daylight saving changes', function () {
    // Clocks go forward on Sun Mar 14 2027: only 47 real hours, still 2 rental days.
    expect(BillableDays::for(TripWindow::fromLocal('2027-03-13 10:00', '2027-03-15 10:00')))->toBe(2)
        // Clocks go back on Sun Nov 7 2027: 49 real hours, still 2 rental days.
        ->and(BillableDays::for(TripWindow::fromLocal('2027-11-06 10:00', '2027-11-08 10:00')))->toBe(2);
});

it('refuses a return before the pickup', function () {
    TripWindow::fromLocal('2027-06-14 10:00', '2027-06-11 10:00');
})->throws(InvalidArgumentException::class);
