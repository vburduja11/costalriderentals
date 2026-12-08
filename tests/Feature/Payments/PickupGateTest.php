<?php

use App\Domain\Inspections\Actions\OverridePickupBalance;
use App\Domain\Inspections\Actions\StartInspection;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\StaffRole;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Olivia Owner']);
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->reservation->update(['balance_cents' => 12000, 'paid_cents' => $this->reservation->total_cents - 12000]);
});

it('blocks the pickup while money is owed', function () {
    expect(fn () => app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk))
        ->toThrow(ValidationException::class, 'Balance $120.00 due. Take the payment before the car goes out.');

    $this->reservation->update(['balance_cents' => 0, 'paid_cents' => $this->reservation->total_cents]);
    expect(app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk)->status)
        ->toBe(InspectionStatus::InProgress);
});

it('lets only the owner start the pickup anyway, with a reason that is logged and shown', function () {
    $override = app(OverridePickupBalance::class);
    expect(fn () => $override->run($this->reservation, $this->clerk, 'Regular customer, pays Friday'))
        ->toThrow(AuthorizationException::class);
    expect(fn () => $override->run($this->reservation, $this->owner, ' '))
        ->toThrow(ValidationException::class, 'reason');

    $override->run($this->reservation, $this->owner, 'Regular customer, pays Friday');

    $r = $this->reservation->refresh();
    expect($r->pickup_override_by)->toBe($this->owner->id)
        ->and($r->pickup_override_owed_cents)->toBe(12000)
        ->and($r->pickup_override_reason)->toBe('Regular customer, pays Friday')
        ->and($r->pickup_override_at)->not->toBeNull();

    $log = Activity::where('description', 'Pickup started with a balance owed')->sole();
    expect($log->causer_id)->toBe($this->owner->id)
        ->and($log->properties->all())->toMatchArray(['owed_cents' => 12000, 'reason' => 'Regular customer, pays Friday']);

    expect(app(StartInspection::class)->run($r, InspectionType::Pickup, $this->clerk)->status)->toBe(InspectionStatus::InProgress);

    $this->actingAs($this->clerk);
    Livewire::test(ViewReservation::class, ['record' => $r->id])
        ->assertSee(['Pickup allowed with $120.00 owed', 'Olivia Owner', 'Regular customer, pays Friday']);
});

it('blocks again if the balance grows after the override', function () {
    app(OverridePickupBalance::class)->run($this->reservation, $this->owner, 'Pays at return');
    $this->reservation->update(['balance_cents' => 15000]);

    expect(fn () => app(StartInspection::class)->run($this->reservation->refresh(), InspectionType::Pickup, $this->clerk))
        ->toThrow(ValidationException::class, 'Balance $150.00 due');
});

it('shows staff the balance with the pay buttons and no override', function () {
    $this->actingAs($this->clerk);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertSee(['Balance $120.00 due', 'Pay on this iPad', 'Send pay link'])
        ->assertActionHidden('overridePickup')
        ->mountAction('checkOut')
        ->assertMountedActionModalSee(['Balance $120.00 due', 'Take the payment before the car goes out.'])
        ->callMountedAction()
        ->assertNoRedirect();
    expect($this->reservation->refresh()->pickup_override_at)->toBeNull();
});

it('lets the owner override from the booking page with a required reason', function () {
    $this->actingAs($this->owner);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertActionVisible('overridePickup')
        ->mountAction('overridePickup')
        ->callMountedAction()
        ->assertHasActionErrors(['reason' => 'required'])
        ->fillForm(['reason' => 'Owner knows the renter'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertRedirect();

    expect($this->reservation->refresh()->pickup_override_reason)->toBe('Owner knows the renter');
});

it('sends staff from the dashboard to the booking when money is owed', function () {
    $this->actingAs($this->clerk);
    Livewire::test(Dashboard::class)
        ->callAction('start', arguments: ['reservation' => $this->reservation->id, 'kind' => 'pickup'])
        ->assertNotified('Balance $120.00 due')
        ->assertRedirect();
    expect($this->reservation->inspection(InspectionType::Pickup)?->status)->not->toBe(InspectionStatus::InProgress);
});
