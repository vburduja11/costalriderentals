<?php

use App\Domain\Booking\DeliveryFee;
use App\Domain\Booking\DeliveryFeeCalculator;
use App\Domain\Booking\DeliveryFeeStatus;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Models\DeliveryZone;
use App\Models\Location;

beforeEach(function () {
    seedTestZips();
    $this->office = Location::factory()->create(['type' => LocationType::Office, 'fee_type' => LocationFeeType::Free, 'zip' => '32548', 'latitude' => 30.413213, 'longitude' => -86.589259]);
    $this->hotel = Location::factory()->create(['type' => LocationType::Hotel, 'fee_type' => LocationFeeType::Zone]);
    $this->zone1 = DeliveryZone::factory()->create(['name' => 'Zone 1', 'min_miles' => 0, 'max_miles' => 5, 'delivery_fee_cents' => 1500, 'collection_fee_cents' => 1500]);
    $this->zone2 = DeliveryZone::factory()->create(['name' => 'Zone 2', 'min_miles' => 5, 'max_miles' => 15, 'delivery_fee_cents' => 2500, 'collection_fee_cents' => 2000]);
    $this->zone3 = DeliveryZone::factory()->create(['name' => 'Zone 3', 'min_miles' => 15, 'max_miles' => 25, 'delivery_fee_cents' => null, 'collection_fee_cents' => null]);
    $this->calc = app(DeliveryFeeCalculator::class);
});

it('is free at the office', function () {
    expect($this->calc->delivery($this->office))->toEqual(new DeliveryFee(DeliveryFeeStatus::Priced, 0));
});

it('uses the flat fee each way at the airport, or waits for a price', function () {
    $airport = Location::factory()->create(['type' => LocationType::Airport, 'fee_type' => LocationFeeType::Flat, 'delivery_fee_cents' => 3500, 'collection_fee_cents' => 3000]);

    expect($this->calc->delivery($airport)->cents)->toBe(3500)
        ->and($this->calc->collection($airport)->cents)->toBe(3000);

    $airport->update(['delivery_fee_cents' => null]);
    expect($this->calc->delivery($airport)->status)->toBe(DeliveryFeeStatus::ToBeConfirmed);
});

it('finds the zone by straight-line miles from the office to the ZIP centre', function () {
    $fee = $this->calc->delivery($this->hotel, '32541'); // Destin, about 6.7 miles

    expect($fee->status)->toBe(DeliveryFeeStatus::Priced)
        ->and($fee->cents)->toBe(2500)
        ->and($fee->zone?->is($this->zone2))->toBeTrue()
        ->and($fee->miles)->toBeGreaterThan(6)->toBeLessThan(7.5)
        ->and($this->calc->collection($this->hotel, '32541')->cents)->toBe(2000);
});

it('lets staff force a ZIP into a zone', function () {
    $this->zone1->zips()->create(['zip' => '32541']);

    expect($this->calc->delivery($this->hotel, '32541')->zone?->is($this->zone1))->toBeTrue();
});

it('shows a zone without a fee as price to be confirmed', function () {
    $fee = $this->calc->delivery($this->hotel, '32566'); // Navarre, about 18 miles

    expect($fee->status)->toBe(DeliveryFeeStatus::ToBeConfirmed)
        ->and($fee->zone?->is($this->zone3))->toBeTrue()
        ->and($fee->cents)->toBeNull();
});

it('asks for a phone quote beyond the zones when there is an open-ended quote zone', function () {
    expect($this->calc->delivery($this->hotel, '33101')->status)->toBe(DeliveryFeeStatus::NotServed);

    DeliveryZone::factory()->create(['name' => 'Outside zones', 'min_miles' => 25, 'max_miles' => null, 'quote_only' => true]);

    expect($this->calc->delivery($this->hotel, '33101')->status)->toBe(DeliveryFeeStatus::QuoteByPhone);
});

it('does not deliver to ZIPs outside Florida or without a ZIP', function () {
    expect($this->calc->delivery($this->hotel, '30301')->status)->toBe(DeliveryFeeStatus::NotServed)
        ->and($this->calc->delivery($this->hotel)->status)->toBe(DeliveryFeeStatus::NeedsAddress);
});

it('quotes by phone at quote-only places', function () {
    $ecp = Location::factory()->create(['type' => LocationType::QuoteOnly, 'fee_type' => LocationFeeType::Quote]);

    expect($this->calc->delivery($ecp)->status)->toBe(DeliveryFeeStatus::QuoteByPhone);
});

it('ignores switched-off zones', function () {
    $this->zone2->update(['is_active' => false]);

    expect($this->calc->delivery($this->hotel, '32541')->status)->toBe(DeliveryFeeStatus::NotServed);
});
