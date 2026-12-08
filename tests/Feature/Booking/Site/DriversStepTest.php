<?php

use App\Domain\Booking\HoldQuote;
use App\Domain\Booking\LineKind;
use App\Livewire\Booking\DriversStep;
use App\Support\UsStates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    $this->fleet = siteFleet();
    $this->hold = ownedHold($this->fleet['sedan']);
});

function fillRenter(Testable $page, array $overrides = []): Testable
{
    $renter = [
        'full_name' => 'Jordan Sample', 'dob' => '1990-04-02', 'email' => 'jordan@example.com', 'phone' => '(850) 555-0100',
        'address_line1' => '123 Example Street', 'city' => 'Fort Walton Beach', 'region' => 'Florida', 'zip' => '32548',
        'license_region' => 'Florida', 'license_expires' => '2030-01-31', 'insurance_company' => 'Sample Mutual', 'insurance_policy' => 'SM-123456-00', 'insurance_expires' => '2030-01-01', ...$overrides,
    ];
    foreach ($renter as $key => $value) {
        $page->set("renter.{$key}", $value);
    }

    return $page->set('photos.renter.front', licensePhoto())->set('consent', true)->set('ageConfirmed', true);
}

it('keeps the driver details encrypted on the hold and moves to review', function () {
    fillRenter(Livewire::test(DriversStep::class, ['hold' => $this->hold]))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('book.review', $this->hold));

    expect($this->hold->refresh()->details['renter']['full_name'])->toBe('Jordan Sample')
        ->and(DB::table('reservation_holds')->value('details'))->not->toContain('Jordan');
});

it('checks every required field and both agreements', function () {
    Livewire::test(DriversStep::class, ['hold' => $this->hold])
        ->call('save')
        ->assertHasErrors(['renter.full_name', 'renter.dob', 'renter.email', 'renter.phone', 'renter.license_expires', 'consent', 'ageConfirmed']);
});

it('needs a license valid through the return date', function () {
    fillRenter(Livewire::test(DriversStep::class, ['hold' => $this->hold]), ['license_expires' => '2027-06-13'])
        ->call('save')
        ->assertHasErrors(['renter.license_expires'])
        ->assertSee('The license must be valid through your return date.');
});

it('applies the minimum age from the business rules', function () {
    setPolicy(['drivers.min_age' => 25]);

    fillRenter(Livewire::test(DriversStep::class, ['hold' => $this->hold]), ['dob' => '2004-01-01'])
        ->call('save')
        ->assertHasErrors(['renter.dob'])
        ->assertSee('Drivers must be at least 25 on the pickup date.');
});

it('adds additional drivers up to the limit and charges the fee', function () {
    setPolicy(['drivers.additional_driver_fee' => 1200, 'drivers.additional_driver_fee_per' => 'day', 'drivers.max_additional_drivers' => 1]);

    $page = fillRenter(Livewire::test(DriversStep::class, ['hold' => $this->hold]))
        ->call('addDriver')
        ->call('addDriver')
        ->assertHasErrors(['drivers'])
        ->assertCount('drivers', 1)
        ->set('drivers.0.full_name', 'Sam Sample')->set('drivers.0.dob', '1988-09-09')
        ->set('drivers.0.license_region', 'Alabama')->set('drivers.0.license_expires', '2029-05-01');
    $key = $page->get('drivers')[0]['key'];
    $page->set("photos.{$key}.front", licensePhoto())->set("photos.{$key}.back", licensePhoto())
        ->call('save')
        ->assertHasNoErrors();

    $line = app(HoldQuote::class)->for($this->hold->refresh())->line(LineKind::AdditionalDriver);
    expect($line?->amountCents)->toBe(3600);
});

it('offers every US state as the license issuing state, and nothing typed by hand', function () {
    expect(UsStates::values())->toHaveCount(52)->toContain('Florida', 'District of Columbia', 'Wyoming', 'Outside the U.S.');

    Livewire::test(DriversStep::class, ['hold' => $this->hold])
        ->assertSeeHtml('<option value="Florida">Florida</option>')
        ->assertSeeHtml('<option value="Outside the U.S.">Outside the U.S.</option>')
        ->set('renter.license_region', 'Florida, United States')->call('save')
        ->assertHasErrors(['renter.license_region' => 'in']);
});
