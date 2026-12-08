<?php

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Agreements\Actions\SignAgreement;
use App\Domain\Agreements\DefaultTerms;
use App\Domain\Agreements\SignatureCapture;
use App\Domain\Booking\Actions\PlaceHold;
use App\Domain\Booking\TripWindow;
use App\Domain\Drivers\LicenseVault;
use App\Domain\Inspections\Actions\CompleteInspection;
use App\Domain\Inspections\Actions\RecordInspectionStep;
use App\Domain\Inspections\Actions\StartInspection;
use App\Domain\Payments\Actions\StartBookingPayment;
use App\Domain\Payments\Gateway\FakePaymentGateway;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Settings\SettingStatus;
use App\Enums\AddonPricingModel;
use App\Enums\DriverApprovalStatus;
use App\Enums\InspectionType;
use App\Enums\LicenseSide;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Enums\PaymentPlan;
use App\Enums\PaymentStatus;
use App\Enums\PhotoAngle;
use App\Enums\ReservationStatus;
use App\Enums\SignatureChannel;
use App\Models\Addon;
use App\Models\AddonUnit;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Reservation;
use App\Models\ReservationHold;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Models\ZipCode;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Intervention\Image\ImageManager;
use Tests\TestCase;

/*
| Feature and Browser tests boot Laravel and run against the MySQL test
| database (coastal_ride_testing), never SQLite: row locks, JSON columns and
| date maths must behave like production (spec I9).
*/
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

pest()->extend(TestCase::class)->in('Unit');

// The two-process race test commits real rows, so it truncates instead of rolling back.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');

/**
 * Set policy values directly, as if the owner had decided them.
 *
 * @param  array<string, mixed>  $values  setting key => value (money in cents)
 */
function setPolicy(array $values, SettingStatus $status = SettingStatus::Approved): void
{
    foreach ($values as $key => $value) {
        Setting::where('key', $key)->firstOrFail()->update(['value' => $value, 'status' => $status]);
    }
}

/** Florida ZIP centres used by booking tests (from the Census file). */
function seedTestZips(): void
{
    foreach ([
        ['32548', 'Fort Walton Beach', 30.413213, -86.589259],
        ['32541', 'Destin', 30.395159, -86.478784],
        ['32566', 'Navarre', 30.425302, -86.892346],
        ['32580', 'Valparaiso', 30.506542, -86.51469],
        ['33101', 'Miami', 25.7743, -80.1937],
    ] as [$zip, $city, $lat, $lng]) {
        ZipCode::updateOrCreate(['zip' => $zip], ['city' => $city, 'latitude' => $lat, 'longitude' => $lng]);
    }
}

/**
 * A small fleet for the customer site: our office, 2 sedans and 1 minivan, one
 * tracked extra (2 booster seats). Time is fixed at Tue Jun 1 2027, 9:00 Central.
 *
 * @return array{office: Location, sedan: VehicleClass, minivan: VehicleClass, booster: Addon}
 */
function siteFleet(): array
{
    test()->seed(SettingsSeeder::class);
    test()->travelTo(CarbonImmutable::parse('2027-06-01 09:00', 'America/Chicago'));

    $office = Location::factory()->create([
        'type' => LocationType::Office, 'name' => 'Our office · 43 Beal Pkwy SE',
        'fee_type' => LocationFeeType::Free, 'zip' => '32548', 'sort' => 1,
    ]);
    $sedan = VehicleClass::factory()->create(['name' => 'Sedan', 'slug' => 'sedan', 'seats' => 5, 'bags' => 2, 'daily_rate_cents' => 7900, 'sort' => 1]);
    $minivan = VehicleClass::factory()->create(['name' => 'Minivan', 'slug' => 'minivan', 'seats' => 8, 'bags' => 4, 'daily_rate_cents' => 12900, 'sort' => 2]);
    Vehicle::factory()->count(2)->for($sedan, 'vehicleClass')->create(['make' => 'Toyota', 'model' => 'Camry', 'year' => 2024]);
    Vehicle::factory()->for($minivan, 'vehicleClass')->create(['make' => 'Toyota', 'model' => 'Sienna', 'year' => 2024]);

    $booster = Addon::factory()->create(['name' => 'Booster seat', 'slug' => 'booster-seat', 'icon' => 'child', 'tracks_units' => true, 'max_per_reservation' => 3, 'price_cents' => 900, 'pricing_model' => AddonPricingModel::PerDay]);
    AddonUnit::factory()->count(2)->for($booster)->create();

    return compact('office', 'sedan', 'minivan', 'booster');
}

/** A live hold the current test session owns (as if step 1 placed it). */
function ownedHold(VehicleClass $class, array $attributes = []): ReservationHold
{
    $hold = app(PlaceHold::class)->run(
        $class,
        TripWindow::fromLocal('2027-06-11 10:00', '2027-06-14 10:00'),
    );
    $hold->update($attributes);
    session(['booking.holds' => [$hold->public_id]]);

    return $hold->refresh();
}

/** Swap Stripe for the in-memory gateway (spec I9). */
function fakeGateway(): FakePaymentGateway
{
    $gateway = new FakePaymentGateway;
    app()->instance(PaymentGateway::class, $gateway);

    return $gateway;
}

/**
 * The siteFleet minivan trip after step 4: renter entered, requirements
 * acknowledged and a 6% sample tax so the total can be charged (paid in full).
 * Minivan 3 days $387 + tax $23.22 = $410.22.
 */
function readyToPay(array $fleet): ReservationHold
{
    TaxRate::create(['name' => 'Sample sales tax', 'rate_bps' => 600, 'applies_to' => null, 'is_active' => true]);
    $fleet['minivan']->update(['deposit_cents' => 25000]);

    return ownedHold($fleet['minivan'], [
        'addons' => null,
        'details' => [
            'renter' => [
                'full_name' => 'Jordan Sample', 'dob' => '1990-04-02', 'email' => 'jordan@example.com', 'phone' => '(850) 555-0100',
                'address_line1' => '123 Example Street', 'city' => 'Fort Walton Beach', 'region' => 'Florida', 'zip' => '32548',
                'license_region' => 'Florida', 'license_expires' => '2030-01-01',
                'insurance_company' => 'Sample Mutual', 'insurance_policy' => 'SM-123456-00', 'insurance_expires' => '2030-01-01',
            ],
            'drivers' => [], 'consent' => true, 'age_confirmed' => true, 'acknowledged_at' => '2027-06-01T09:00:00-05:00',
        ],
    ]);
}

/**
 * Post a Stripe event to the webhook, signed the way Stripe signs it.
 *
 * @param  array<string, mixed>  $object  the data.object
 */
function stripeWebhook(string $type, array $object, ?string $eventId = null, ?string $secret = null): TestResponse
{
    $secret ??= (string) config('services.stripe.webhook_secret');
    $payload = json_encode([
        'id' => $eventId ?? 'evt_test_'.bin2hex(random_bytes(6)),
        'object' => 'event',
        'type' => $type,
        'api_version' => config('services.stripe.api_version'),
        'livemode' => false,
        'created' => time(),
        'data' => ['object' => $object],
    ], JSON_THROW_ON_ERROR);
    $time = time();
    $signature = hash_hmac('sha256', "{$time}.{$payload}", $secret);

    return test()->call('POST', '/stripe/webhook', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$time},v1={$signature}",
    ], $payload);
}

/** A real (GD-drawn) photo, big enough to pass the license checks. */
function licensePhoto(string $name = 'license.jpg', int $width = 1000, int $height = 630): UploadedFile
{
    // Tests travel in time; Livewire would otherwise treat the fresh upload as a day old and delete it.
    config(['livewire.temporary_file_upload.cleanup' => false]);
    $jpeg = (string) ImageManager::gd()->create($width, $height)->fill('#2a6f97')->toJpeg(80);

    return UploadedFile::fake()->createWithContent($name, $jpeg);
}

/**
 * A paid, confirmed siteFleet minivan booking for Jordan Sample with one licence photo
 * (the renter is the primary driver).
 */
function confirmedBooking(array $fleet): Reservation
{
    $hold = readyToPay($fleet);
    app(LicenseVault::class)->storeForHold(licensePhoto(), $hold, 'renter', LicenseSide::Front);
    app(StartBookingPayment::class)->run($hold, PaymentPlan::Full);
    $reservation = Reservation::query()->latest('id')->firstOrFail();
    $reservation->update(['status' => ReservationStatus::Confirmed]);
    // Paid with the Visa test card.
    $reservation->payments()->latest('id')->firstOrFail()->update([
        'status' => PaymentStatus::Succeeded, 'card_brand' => 'visa', 'card_last4' => '4242',
        'card_exp_month' => 12, 'card_exp_year' => (int) date('Y') + 3, 'card_funding' => 'credit',
    ]);

    return $reservation->refresh();
}

/** A drawn signature from the pad, as a PNG data URL. */
function signaturePng(bool $blank = false): string
{
    $img = imagecreatetruecolor(600, 200);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));
    if (! $blank) {
        $ink = imagecolorallocate($img, 11, 27, 51);
        imagesetthickness($img, 4);
        for ($x = 40; $x < 540; $x += 20) {
            imageline($img, $x, 120 + (int) (30 * sin($x / 30)), $x + 20, 120 + (int) (30 * sin(($x + 20) / 30)), $ink);
        }
    }
    ob_start();
    imagepng($img);

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

/** Everything a renter gives on the signing screen: all 10 initials and the 4 acknowledgements. */
function fullCapture(array $overrides = []): SignatureCapture
{
    $template = DefaultTerms::ensureActive();
    $initialed = collect($template->terms())->mapWithKeys(fn ($t) => ['term_'.$t['number'] => now()->subMinutes(2)->toIso8601String()])->all();

    return new SignatureCapture(...array_merge([
        'signerName' => 'Jordan Sample',
        'initials' => 'JS',
        'initialedAt' => $initialed,
        'acknowledged' => array_keys($template->acknowledgements()),
        'imageDataUrl' => signaturePng(),
        'ip' => '203.0.113.9',
        'userAgent' => 'Pest',
        'deviceLabel' => 'Counter iPad',
    ], $overrides));
}

/** A JPEG as the iPad camera would send it. */
function carPhotoBytes(string $color = '#9fb4c2'): string
{
    return (string) ImageManager::gd()->create(800, 520)->fill($color)->toJpeg(80);
}

/** Paid booking with a car assigned, the driver approved and the agreement signed: ready for the keys. */
function readyForPickup(array $fleet, User $clerk): Reservation
{
    $reservation = confirmedBooking($fleet);
    $vehicle = Vehicle::query()->where('vehicle_class_id', $reservation->vehicle_class_id)->firstOrFail();
    $vehicle->update(['odometer' => 27_100]);
    // Paid in full: the pickup is blocked while money is owed.
    $reservation->update(['vehicle_id' => $vehicle->id, 'paid_cents' => $reservation->total_cents, 'balance_cents' => 0]);
    $reservation->drivers()->each(fn ($d) => $d->update(['approval_status' => DriverApprovalStatus::Approved]));
    $agreement = app(PrepareAgreement::class)->run($reservation, $clerk);
    app(SignAgreement::class)->run($agreement, fullCapture(), SignatureChannel::IpadCounter, $clerk);

    return $reservation->refresh();
}

/** Runs all 5 steps of an inspection on the domain actions. */
function runInspection(Reservation $reservation, InspectionType $type, User $clerk, int $odometer, int $fuel, ?callable $damageStep = null): Inspection
{
    $steps = app(RecordInspectionStep::class);
    $inspection = app(StartInspection::class)->run($reservation, $type, $clerk);
    foreach (PhotoAngle::required() as $angle) {
        $steps->addPhoto($inspection, $angle, carPhotoBytes());
    }
    $steps->photosDone($inspection);
    $steps->milesAndFuel($inspection, $odometer, $fuel);
    $steps->checks($inspection, true);
    if ($damageStep) {
        $damageStep($steps, $inspection);
    } else {
        if ($inspection->isReturn()) {
            foreach (PhotoAngle::required() as $angle) {
                $steps->compare($inspection, $angle, 'same');
            }
        }
        $steps->damageDone($inspection, true);
    }

    return app(CompleteInspection::class)->run($inspection->refresh(), 'Jordan Sample', signaturePng(), $clerk, '203.0.113.9', 'Pest');
}

/** The booking payment went through on the fake gateway and the card was saved for later (setup_future_usage). */
function paidWithSavedCard(Reservation $reservation): Reservation
{
    $payment = $reservation->payments()->oldest('id')->firstOrFail();
    $gateway = app(PaymentGateway::class);
    assert($gateway instanceof FakePaymentGateway);
    $gateway->pay((string) $payment->stripe_payment_intent_id);
    $payment->update(['status' => PaymentStatus::Succeeded, 'stripe_payment_method_id' => 'pm_fake_card', 'captured_cents' => $payment->amount_cents, 'paid_at' => now()]);
    $reservation->update(['paid_cents' => $payment->amount_cents, 'balance_cents' => max(0, $reservation->total_cents - $payment->amount_cents)]);

    return $reservation->refresh();
}
