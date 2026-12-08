<?php

use App\Enums\StaffRole;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/* Spec I4: global search on reservation number, customer name, phone, email, unit number, plate (+ Stripe payment ID). */

beforeEach(function () {
    Storage::fake('local');
    Mail::fake();
    $this->seed(RolesAndPermissionsSeeder::class);
    fakeGateway();
    $this->actingAs(User::factory()->withRole(StaffRole::CounterStaff)->withAppMfa()->create());
    Filament::setCurrentPanel('admin');
    $this->reservation = confirmedBooking(siteFleet());
    $this->vehicle = Vehicle::where('vehicle_class_id', $this->reservation->vehicle_class_id)->firstOrFail();
    $this->reservation->update(['vehicle_id' => $this->vehicle->id]);
    $this->booking = ReservationResource::getUrl('view', ['record' => $this->reservation]);
});

/** @return list<string> every result URL Filament's global search returns */
function searchUrls(string $q): array
{
    return collect(Filament::getGlobalSearchProvider()->getResults($q)?->getCategories() ?? [])
        ->flatten(1)->map(fn ($r) => $r->url)->values()->all();
}

it('finds the booking from its number, with or without the #', function (string $q) {
    expect(searchUrls(str_replace('{n}', $this->reservation->number, $q)))->toContain($this->booking);
})->with(['{n}', '#{n}']);

it('finds the booking from the renter’s name, email and phone, and the car’s plate', function () {
    $c = $this->reservation->customer;
    foreach ([$c->last_name, $c->email, $c->phone, $this->vehicle->plate] as $q) {
        expect(searchUrls($q), "search \"{$q}\"")->toContain($this->booking);
    }
});

it('finds the booking from a Stripe payment ID', function () {
    $pi = $this->reservation->payments()->firstOrFail()->stripe_payment_intent_id;
    expect($pi)->toStartWith('pi_')->and(searchUrls($pi))->toContain($this->booking);
});

it('finds the customer from their name and phone, not only their email', function () {
    $c = $this->reservation->customer;
    $page = CustomerResource::getUrl('view', ['record' => $c]);
    foreach ([$c->first_name.' '.$c->last_name, $c->phone, $c->email] as $q) {
        expect(searchUrls($q), "search \"{$q}\"")->toContain($page);
    }
});

it('finds the car from its plate', function () {
    expect(searchUrls($this->vehicle->plate))->toContain(VehicleResource::getUrl('view', ['record' => $this->vehicle]));
});
