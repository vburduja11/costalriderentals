<?php

use App\Domain\Drivers\LicenseVault;
use App\Enums\LicenseSide;
use App\Models\ReservationHold;
use Database\Seeders\DemoSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;

beforeEach(function () {
    $this->seed(SettingsSeeder::class);
    Artisan::call('zips:import');
    $this->seed(DemoSeeder::class);
});

/** Steps 1–4 with the demo fleet, from the homepage to the review step. */
function bookToReview(mixed $page, string $shots, string $search): mixed
{
    $page->assertSee('Find Your Perfect Coastal Ride')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: "{$shots}-home")
        ->click("@{$search}")
        ->assertSee($search === 'search-phone' ? 'Our office' : 'Find your ride for the coast') // phones: Figma M02 trip header
        ->assertSee('Toyota Sienna')
        ->screenshot(fullPage: true, filename: "{$shots}-step1")
        ->click('@select-minivan')
        ->assertSee('Enhance your trip')
        ->assertSee('Vehicle held for you')
        ->click('@add-booster-seat')
        ->assertSee('Added × 1')
        ->screenshot(fullPage: true, filename: "{$shots}-step2")
        ->click('@continue')
        ->assertSee('Who’s driving?');

    foreach ([
        'renter-full_name' => 'Jordan Sample', 'renter-dob' => '1990-04-02', 'renter-email' => 'jordan@example.com',
        'renter-phone' => '(850) 555-0100', 'renter-address_line1' => '123 Example Street', 'renter-city' => 'Fort Walton Beach',
        'renter-region' => 'Florida', 'renter-zip' => '32548',
        'renter-license_expires' => now()->addYears(3)->toDateString(),
        'renter-insurance_company' => 'Sample Mutual', 'renter-insurance_policy' => 'SM-123456-00', 'renter-insurance_expires' => now()->addYears(1)->toDateString(),
    ] as $field => $value) {
        $page->type("@{$field}", $value);
    }
    $page->select('@renter-license_region', 'Florida');

    // Pest's in-process server can't take multipart uploads, so the photo is stored for this checkout directly.
    // The real browser upload is covered by tests/e2e/booking-flow.cjs (npm run e2e).
    app(LicenseVault::class)->storeForHold(
        new UploadedFile(base_path('tests/e2e/fixtures/sample-license.jpg'), 'sample-license.jpg', 'image/jpeg', null, true),
        ReservationHold::latest('id')->firstOrFail(), 'renter', LicenseSide::Front,
    );

    return $page->check('@consent')
        ->check('@age-confirmed')
        ->screenshot(fullPage: true, filename: "{$shots}-step3")
        ->click('@continue')
        ->assertSee('Review your trip')
        ->assertSee('Jordan Sample (primary)')
        ->assertSee('Booster seat')
        ->assertSee('Rental requirements')
        ->assertNoJavaScriptErrors()
        ->screenshot(fullPage: true, filename: "{$shots}-step4");
}

it('books on desktop up to the payment step', function () {
    bookToReview(visit('/')->resize(1440, 900), 'phase4-desktop', 'search-desktop')
        ->check('@acknowledge')
        ->click('@continue')
        ->assertSee('Secure payment')
        ->assertSee('Pay in full today')
        ->assertDontSee('reservation deposit');
});

// The card payment itself (Stripe iframe, 4242 test card, confirmation) is checked by
// tests/e2e/booking-flow.cjs with Playwright against the running app: npm run e2e.

it('books on a phone up to the review step', function () {
    bookToReview(visit('/')->resize(390, 844), 'phase4-mobile', 'search-phone');
});

it('uses the compact Figma mobile layouts on a phone', function () {
    visit('/book')->resize(390, 844)
        ->assertVisible('@edit-trip')
        ->assertMissing('#trip-form')
        ->click('@edit-trip')
        ->assertVisible('#trip-form')
        ->assertNoJavaScriptErrors();

    visit('/cars/minivan')->resize(390, 844)
        ->assertSee('Before you book')
        ->assertSee('Check dates')
        ->assertNoJavaScriptErrors();
});
