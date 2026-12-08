<?php

use App\Domain\Reports\ReportData;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Filament\Pages\Reports;
use App\Models\Refund;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleCost;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Figma 174:9384 / 180:9915. Time is frozen at Jun 1, 2027 09:00. */
beforeEach(function () {
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->manager = User::factory()->withRole(StaffRole::Manager)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->fleet = siteFleet();
    $this->sienna = Vehicle::where('vehicle_class_id', $this->fleet['minivan']->id)->sole();
    $this->reservation = paidWithSavedCard(confirmedBooking($this->fleet));
    $this->reservation->update(['vehicle_id' => $this->sienna->id]);
    $this->actingAs($this->manager);
});

it('adds up money in, rentals, cars rented and the average trip for the month', function () {
    VehicleCost::factory()->for($this->sienna)->create(['amount_cents' => 8900, 'incurred_on' => '2027-06-03', 'notes' => 'Oil change']);
    Refund::create(['payment_id' => $this->reservation->payments()->sole()->id, 'reservation_id' => $this->reservation->id, 'amount_cents' => 1022,
        'reason' => 'goodwill', 'status' => RefundStatus::Succeeded, 'processed_at' => now()]);

    $report = new ReportData('month');
    $sienna = $report->cars()->firstWhere('vehicle.id', $this->sienna->id);

    expect($report->label())->toBe('June 2027')
        ->and($report->moneyIn())->toBe(40000)
        ->and($report->rentals())->toBe(1)
        ->and($report->averageDays())->toBe(3.0)
        ->and($report->bySource())->toBe(['web' => 1, 'phone' => 0, 'walk_in' => 0])
        ->and($sienna['days'])->toBe(3)
        ->and($sienna['percent'])->toBe(10)
        ->and($sienna['cents'])->toBe(40000)
        ->and($sienna['costs'])->toBe(8900)
        ->and($sienna['net'])->toBe(31100)
        ->and($sienna['perDay'])->toBe(13333)
        ->and($sienna['verdict'])->toBe('Top earner')
        ->and($report->utilization())->toBe(3) // 3 car-days of 3 cars × 30 days
        ->and($report->popular())->toBe([['name' => 'Minivan', 'percent' => 100, 'cents' => 40000, 'cars' => 1]]);
});

it('leaves out cancelled bookings and compares with the month before', function () {
    $this->reservation->update(['status' => ReservationStatus::Cancelled]);

    $report = new ReportData('month');
    expect($report->rentals())->toBe(0)
        ->and($report->rentals($report->prevFrom, $report->prevTo))->toBe(0)
        ->and($report->prevLabel())->toBe('vs May')
        ->and((new ReportData('week', CarbonImmutable::parse('2027-06-02', 'America/Chicago')))->label())->toBe('May 31 – Jun 6');
});

it('shows the overview and every-car report, and downloads a CSV', function () {
    $this->get('/admin/reports')->assertOk()
        ->assertSee(['Reports', 'How the business is doing. Pick a time range, then download if you need it.', 'Money in', '$410.22', 'Rentals', 'Cars rented out', 'Average rental', '3 days'])
        ->assertSee(['Money in by week', 'Most popular', 'Minivan', 'Busiest cars this month', '2024 Toyota Sienna', 'Download']);

    Livewire::test(Reports::class)->set('tab', 'cars')
        ->assertSee(['How every car is doing', 'Money in from all cars', 'Cars sitting idle', 'Days rented', 'Left after costs', '3 of 30 days · 10%', 'Top earner', 'Sitting idle', 'Cars to watch', 'Money in by vehicle type'])
        ->set('mode', 'week')->assertSee('of 7 days')
        ->call('download')->assertFileDownloaded('report-week-2027-05-31.csv');
});

it('is for managers and the owner only', function () {
    $this->actingAs(User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create());

    $this->get('/admin/reports')->assertForbidden();
});
