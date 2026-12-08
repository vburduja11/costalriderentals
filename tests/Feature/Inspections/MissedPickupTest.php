<?php

use App\Domain\Inspections\Actions\StartInspection;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    $r = confirmedBooking(siteFleet());
    $vehicle = Vehicle::query()->where('vehicle_class_id', $r->vehicle_class_id)->firstOrFail();
    $vehicle->update(['odometer' => 30_000]);
    // Went out on paper: no iPad pickup inspection.
    $r->update(['vehicle_id' => $vehicle->id, 'status' => ReservationStatus::CheckedOut, 'checked_out_at' => now()->subDay(), 'paid_cents' => $r->total_cents, 'balance_cents' => 0]);
    $this->reservation = $r->refresh();
});

it('asks for the pickup mileage and fuel, then the return works with extra miles and refuel', function () {
    expect(fn () => app(StartInspection::class)->run($this->reservation, InspectionType::Return, $this->clerk))
        ->toThrow(ValidationException::class, StartInspection::NO_PICKUP);

    $this->actingAs($this->clerk);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertSee('Add pickup mileage and fuel')
        ->assertActionHidden('checkIn')
        ->callAction('missedPickup', ['odometer' => 30_000, 'fuel' => 8])
        ->assertHasNoActionErrors()
        ->assertRedirectContains('/inspections/');

    $pickup = $this->reservation->refresh()->inspection(InspectionType::Pickup);
    expect($pickup->isCompleted())->toBeTrue()->and($pickup->odometer)->toBe(30_000);

    $return = runInspection($this->reservation, InspectionType::Return, $this->clerk, 30_250, 6);
    expect($return->isCompleted())->toBeTrue()
        ->and($this->reservation->refresh()->status)->toBe(ReservationStatus::Returned);
});
