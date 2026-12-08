<?php

use App\Enums\StaffRole;
use App\Filament\Resources\Reservations\Pages\ViewReservation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * The "Take action" menu is a shortcut. It must not change the Next step panel: there the main
 * action stays a big "Start check-out" button (Figma 176-9614), not a menu link.
 */

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->clerk = User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create();
    $this->reservation = readyForPickup(siteFleet(), $this->clerk);
    $this->travelTo($this->reservation->pickup_at->copy()->subHour());
    $this->actingAs($this->clerk);
});

it('keeps "Start check-out" as the big next-step button while the menu offers "Start pickup"', function () {
    $html = Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])->html();

    expect($html)->toContain('Start pickup');
    // The next-step button: a real button (not a grouped menu item) labelled Start check-out.
    expect(preg_match('#<button[^>]*class="[^"]*fi-btn[^"]*"[^>]*>(?:(?!</button>).)*Start check-out#s', $html))->toBe(1);
});

it('opens the same check-out from the menu shortcut', function () {
    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->assertActionVisible('startPickup')
        ->callAction('startPickup')
        ->assertRedirectContains('/run'); // straight into the pickup inspection, as from the next-step button
});

it('opens the full Record cash form from the menu, with its heading and save button', function () {
    setPolicy(['money.cash_enabled' => true]);
    $this->reservation->update(['balance_cents' => 10_000]);

    Livewire::test(ViewReservation::class, ['record' => $this->reservation->id])
        ->mountAction('recordCashShortcut')
        ->assertMountedActionModalSee(['Record cash · balance $100.00', 'Save cash payment', 'Count the cash with the renter']);
});
