<?php

use App\Domain\Payments\Actions\RecordCashPayment;
use App\Domain\Payments\Actions\StartBookingPayment;
use App\Enums\PaymentPlan;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Mail\BookingConfirmed;
use App\Mail\PayLink;
use App\Models\Reservation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** An online checkout the renter never finished paying ("Waiting for payment"). */
beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->owner = User::factory()->withRole(StaffRole::Owner)->withAppMfa()->create(['name' => 'Olivia Owner']);
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create(['name' => 'Sarah T.']);
    app(StartBookingPayment::class)->run(readyToPay(siteFleet()), PaymentPlan::Full);
    $this->reservation = Reservation::sole();
    expect($this->reservation->status)->toBe(ReservationStatus::PendingPayment);
});

it('only shows buttons that work, and the pay link sends', function () {
    $this->actingAs($this->owner);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertSee(['Send pay link', 'Pay on this iPad'])
        ->assertDontSee(['Start pickup anyway', 'Record cash payment'])
        ->callAction('payLink')
        ->assertNotified('Pay link sent to jordan@example.com');

    Mail::assertQueued(PayLink::class);
});

it('confirms an unpaid booking when the full total is paid in cash', function () {
    setPolicy(['money.cash_enabled' => true]);
    expect(fn () => app(RecordCashPayment::class)->run($this->reservation, $this->clerk, 10000))
        ->toThrow(ValidationException::class, 'take the full total');

    app(RecordCashPayment::class)->run($this->reservation, $this->clerk, $this->reservation->total_cents);

    $r = $this->reservation->refresh();
    expect($r->status)->toBe(ReservationStatus::Confirmed)
        ->and($r->balance_cents)->toBe(0)
        ->and($r->payment_expires_at)->toBeNull()
        ->and($r->currentAgreement())->not->toBeNull();
    Mail::assertQueued(BookingConfirmed::class);
});

it('shows record cash on an unpaid booking once cash is on', function () {
    setPolicy(['money.cash_enabled' => true]);
    $this->actingAs($this->clerk);
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertSee('Record cash payment')
        ->assertActionVisible('recordCash');
});
