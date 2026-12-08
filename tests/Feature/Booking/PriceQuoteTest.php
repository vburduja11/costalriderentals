<?php

use App\Domain\Booking\LineKind;
use App\Domain\Booking\PriceQuoter;
use App\Domain\Booking\QuoteRequest;
use App\Domain\Booking\TripWindow;
use App\Domain\Settings\SettingStatus;
use App\Enums\AddonPricingModel;
use App\Enums\FeePer;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Models\Addon;
use App\Models\DeliveryZone;
use App\Models\Fee;
use App\Models\Location;
use App\Models\TaxRate;
use App\Models\VehicleClass;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    seedTestZips();
    $this->office = Location::factory()->create(['type' => LocationType::Office, 'fee_type' => LocationFeeType::Free, 'zip' => '32548', 'latitude' => 30.413213, 'longitude' => -86.589259]);
    $this->minivan = VehicleClass::factory()->create(['name' => 'Minivan', 'daily_rate_cents' => 12900]);
    $this->trip = TripWindow::fromLocal('2027-06-11 10:00', '2027-06-14 10:00');
    $this->quoter = app(PriceQuoter::class);
});

function sampleRequest(array $overrides = []): QuoteRequest
{
    return new QuoteRequest(...[
        'vehicleClass' => test()->minivan,
        'window' => test()->trip,
        'pickupPlace' => test()->office,
        'returnPlace' => test()->office,
        ...$overrides,
    ]);
}

it('prices the sample trip: Minivan, Fri Jun 11 to Mon Jun 14 2027, 3 days × $129 = $387', function () {
    $quote = $this->quoter->quote(sampleRequest());

    expect($quote->billableDays)->toBe(3)
        ->and($quote->line(LineKind::Rental)?->amountCents)->toBe(38700)
        ->and($quote->line(LineKind::Rental)?->description)->toBe('Minivan · 3 days × $129.00')
        ->and($quote->totalCents())->toBe(38700)
        // Taxes and fees are not decided yet, so this is not a final price.
        ->and($quote->isFinal())->toBeFalse()
        ->and($quote->pending())->toContain('Taxes and fees are not set yet.');
});

it('uses the weekly rate for full weeks, never charging more than a week for the extra days', function () {
    $this->minivan->update(['weekly_rate_cents' => 70000]);

    $tenDays = $this->quoter->quote(sampleRequest(['window' => TripWindow::fromLocal('2027-06-01 10:00', '2027-06-11 10:00')]));
    $thirteen = $this->quoter->quote(sampleRequest(['window' => TripWindow::fromLocal('2027-06-01 10:00', '2027-06-14 10:00')]));

    expect($tenDays->line(LineKind::Rental)?->amountCents)->toBe(70000 + 3 * 12900)
        ->and($thirteen->line(LineKind::Rental)?->amountCents)->toBe(70000 + 70000);

    $this->minivan->update(['weekly_rate_cents' => null]);
    expect($this->quoter->quote(sampleRequest(['window' => TripWindow::fromLocal('2027-06-01 10:00', '2027-06-11 10:00')]))->line(LineKind::Rental)?->amountCents)
        ->toBe(10 * 12900);
});

it('adds every line once the owner has decided the prices, with tax on taxable lines', function () {
    $seat = Addon::factory()->create(['name' => 'Infant car seat', 'pricing_model' => AddonPricingModel::PerDay, 'price_cents' => 1200, 'max_charge_cents' => 3000]);
    $cooler = Addon::factory()->create(['name' => 'Cooler', 'pricing_model' => AddonPricingModel::PerTrip, 'price_cents' => 1500]);
    $hotel = Location::factory()->create(['type' => LocationType::Hotel, 'fee_type' => LocationFeeType::Zone]);
    DeliveryZone::factory()->create(['name' => 'Zone 2', 'min_miles' => 5, 'max_miles' => 15, 'delivery_fee_cents' => 2500, 'collection_fee_cents' => 2000]);
    Fee::create(['key' => 'rental_surcharge', 'label' => 'Rental surcharge', 'amount_cents' => 200, 'per' => FeePer::Day, 'taxable' => true]);
    TaxRate::create(['name' => 'Florida sales tax', 'rate_bps' => 600]);
    TaxRate::create(['name' => 'County surtax', 'rate_bps' => 100, 'applies_to' => ['rental']]);

    setPolicy([
        'drivers.additional_driver_fee' => 1250, 'drivers.additional_driver_fee_per' => 'day', 'drivers.max_additional_drivers' => 2,
        'drivers.under_25_surcharge_enabled' => true, 'drivers.under_25_surcharge' => 2500, 'drivers.under_25_surcharge_per' => 'day',
        'booking.addon_prices' => [], 'booking.delivery_zones' => [], 'money.taxes_and_fees' => [],
    ]);

    $quote = $this->quoter->quote(sampleRequest([
        'pickupPlace' => $hotel, 'pickupZip' => '32541',
        'returnPlace' => $hotel, 'returnZip' => '32541',
        'addons' => [$seat->id => 1, $cooler->id => 1],
        'additionalDrivers' => 1,
        'youngestDriverAge' => 23,
    ]));

    $amounts = collect($quote->lines)->map(fn ($l) => [$l->kind->value, $l->amountCents])->all();

    expect($amounts)->toBe([
        ['rental', 38700],
        ['addon', 1500],   // Cooler, per trip
        ['addon', 3000],   // Infant car seat: $12/day × 3 = $36, capped at $30 per rental
        ['delivery', 2500],
        ['collection', 2000],
        ['additional_driver', 3750],
        ['underage', 7500],
        ['surcharge', 600],
        ['tax', 3573],     // 6% of $595.50
        ['tax', 387],      // 1% of the rental only
    ])->and($quote->totalCents())->toBe(63510)
        ->and($quote->pending())->toBe([])
        ->and($quote->isFinal())->toBeTrue();
});

it('marks lines whose rule is not approved, and never makes up a missing price', function () {
    $seat = Addon::factory()->create(['name' => 'Infant car seat', 'pricing_model' => null, 'price_cents' => null]);
    $cooler = Addon::factory()->create(['name' => 'Cooler', 'pricing_model' => AddonPricingModel::PerTrip, 'price_cents' => 1500]);
    TaxRate::create(['name' => 'Florida sales tax', 'rate_bps' => 600]);

    $quote = $this->quoter->quote(sampleRequest(['addons' => [$seat->id => 1, $cooler->id => 1], 'additionalDrivers' => 1]));

    $seatLine = collect($quote->lines)->first(fn ($l) => $l->description === 'Infant car seat');
    $coolerLine = collect($quote->lines)->first(fn ($l) => str_starts_with($l->description, 'Cooler'));

    expect($seatLine->amountCents)->toBeNull()
        ->and($seatLine->status)->toBe(SettingStatus::PriceToBeConfirmed)
        ->and($coolerLine->amountCents)->toBe(1500)
        ->and($coolerLine->status)->toBe(SettingStatus::PriceToBeConfirmed) // rule 25 not approved yet
        ->and($quote->line(LineKind::Tax)?->status)->not->toBe(SettingStatus::Approved)
        ->and($quote->pending())->toContain('Infant car seat: price to be confirmed.')
        ->and($quote->pending())->toContain('Additional driver fee is not set yet.')
        ->and($quote->isFinal())->toBeFalse();
});

it('rounds tax half up to the cent', function () {
    $compact = VehicleClass::factory()->create(['name' => 'Compact', 'daily_rate_cents' => 1250]);
    TaxRate::create(['name' => 'Sales tax', 'rate_bps' => 700]);

    $quote = $this->quoter->quote(sampleRequest(['vehicleClass' => $compact, 'window' => TripWindow::fromLocal('2027-06-11 10:00', '2027-06-12 10:00')]));

    expect($quote->line(LineKind::Tax)?->amountCents)->toBe(88); // 7% of $12.50 = 87.5¢
});

it('does not charge the under-25 surcharge when the owner turned it off', function () {
    setPolicy(['drivers.under_25_surcharge_enabled' => false]);

    $quote = $this->quoter->quote(sampleRequest(['youngestDriverAge' => 22]));

    expect($quote->line(LineKind::Underage))->toBeNull()
        ->and($quote->pending())->not->toContain('Under-25 surcharge is not decided yet.');
});
