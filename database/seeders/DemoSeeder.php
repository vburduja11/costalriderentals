<?php

namespace Database\Seeders;

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Agreements\Actions\SignAgreement;
use App\Domain\Agreements\SignatureCapture;
use App\Domain\Drivers\LicenseVault;
use App\Domain\Inspections\Actions\CompleteInspection;
use App\Domain\Inspections\Actions\RecordInspectionStep;
use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Domain\Inspections\Actions\StartInspection;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\AddonPricingModel;
use App\Enums\AddonUnitStatus;
use App\Enums\DepositStatus;
use App\Enums\DriverApprovalStatus;
use App\Enums\FeePer;
use App\Enums\InspectionStatus;
use App\Enums\InspectionType;
use App\Enums\LicenseSide;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\PhotoAngle;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Enums\SignatureChannel;
use App\Enums\StaffRole;
use App\Enums\VehicleCostType;
use App\Enums\VehicleStatus;
use App\Models\Addon;
use App\Models\Agreement;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Fee;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\NumberSequence;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleClass;
use App\Models\ZipCode;
use App\Support\Images\WebpImage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\ImageManager;
use RuntimeException;

/**
 * Fictional sample fleet, extras and places for local work and demos. Never run in
 * production. Policy values get sample answers marked "Needs client approval" so the
 * whole flow can be tried; the owner's real values replace them in the admin.
 *
 *   php artisan db:seed --class=DemoSeeder
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo seeder never runs in production.');
        }

        $this->places();
        $this->fleet();
        $this->extras();
        $this->samplePolicies();
        $this->sampleCustomers();
        $this->sampleIdDetails();
        $this->sampleInsurance();
        $this->sampleAgreements();
        $this->sampleInspections();
        $this->samplePayments();
        $this->sampleToday();

        // For the demo the owner treats every rule as approved (php artisan demo:approve-all).
        if (User::role(StaffRole::Owner->value)->exists()) {
            Artisan::call('demo:approve-all');
        }
    }

    /**
     * Today at the counter (Figma 175:9332 / 154:3712): a pickup in two hours that still needs
     * signing, a car that is an hour late back, and an evening delivery with no driver yet.
     */
    private function sampleToday(): void
    {
        if (Customer::where('email', 'jordan.reyes@example.com')->exists()) {
            return;
        }
        $make = function (string $first, string $last, string $email, string $phone, string $unit, CarbonInterface $pickup, CarbonInterface $return, array $extra = []) {
            $customer = Customer::create(['first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => $phone, 'address_line1' => '100 Sample St', 'city' => 'Fort Walton Beach', 'state' => 'FL', 'zip' => '32548']);
            $car = Vehicle::where('unit_number', $unit)->firstOrFail();
            $days = max(1, (int) ceil($pickup->diffInHours($return) / 24));
            $total = $car->vehicleClass->daily_rate_cents * $days;
            $r = Reservation::factory()->create([
                'number' => 'CR-'.NumberSequence::take('reservation', null, 10001), 'customer_id' => $customer->id,
                'vehicle_class_id' => $car->vehicle_class_id, 'vehicle_id' => $car->id, 'pickup_at' => $pickup, 'return_at' => $return,
                'billable_days' => $days, 'daily_rate_cents' => $car->vehicleClass->daily_rate_cents, 'subtotal_cents' => $total,
                'total_cents' => $total, 'paid_cents' => $total, 'balance_cents' => 0, 'confirmed_at' => now()->subDays(6), ...$extra,
            ]);
            $r->lines()->create(['kind' => 'rental', 'description' => $car->vehicleClass->name.' · '.$days.' days × $'.number_format($car->vehicleClass->daily_rate_cents / 100, 2),
                'quantity' => $days, 'unit_cents' => $car->vehicleClass->daily_rate_cents, 'amount_cents' => $total, 'taxable' => true, 'sort' => 0]);
            $driver = Driver::create(['customer_id' => $customer->id, 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'date_of_birth' => '1988-08-08',
                'license_state' => 'Florida', 'license_expires_on' => now()->addYears(3)->toDateString(), 'approval_status' => DriverApprovalStatus::Approved, 'reviewed_at' => now()->subDay()]);
            $r->drivers()->attach($driver->id, ['role' => 'primary', 'fee_cents' => 0]);

            return $r;
        };

        $soon = now()->addHours(2)->startOfHour();
        $jordan = $make('Jordan', 'Reyes', 'jordan.reyes@example.com', '(850) 555-0142', 'CRR-201', $soon, $soon->copy()->addDays(3));
        app(PrepareAgreement::class)->run($jordan);
        app(ScheduleInspection::class)->run($jordan, InspectionType::Pickup);

        $alex = $make('Alex', 'Romero', 'alex.r@example.com', '(850) 555-0187', 'CRR-205', now()->subDays(4)->setTime(9, 0), now()->subHour()->startOfHour(),
            ['status' => ReservationStatus::CheckedOut, 'checked_out_at' => now()->subDays(4)->setTime(9, 10)]);
        // Out on the road: it left with a pickup record (mileage and fuel), so the return can be checked in.
        $alex->inspections()->create(['type' => InspectionType::Pickup, 'vehicle_id' => $alex->vehicle_id, 'status' => InspectionStatus::Completed,
            'odometer' => (int) $alex->vehicle?->odometer, 'fuel_eighths' => 8, 'started_at' => $alex->checked_out_at, 'completed_at' => $alex->checked_out_at]);

        $evening = now()->addHours(5)->startOfHour();
        $make('Chris', 'Morgan', 'chris.m@example.com', '(850) 555-0121', 'CRR-208', $evening, $evening->copy()->addDays(2),
            ['pickup_address' => ['line1' => '1 Sample Resort Dr, Destin', 'zip' => '32541'], 'customer_notes' => 'Please call when you are 10 minutes away.']);
    }

    /**
     * Payments & deposits in each state the list shows: rentals paid, a deposit on hold, Dana's
     * returned trip waiting for "keep or release", a cancelled booking with a refund to send and a
     * declined card. Sample rows have made-up Stripe ids (pi_sample_…): nothing exists in Stripe,
     * so pressing a money button on them shows Stripe's "No such payment_intent" message.
     */
    private function samplePayments(): void
    {
        if (Deposit::query()->exists()) {
            return;
        }
        $cards = ['priya.n@example.com' => ['visa', '4242'], 'marcus.lee@example.com' => ['mastercard', '5100'], 'dana.w@example.com' => ['amex', '1005']];
        $n = 0;
        $pay = function (Reservation $r, array $attrs) use (&$n) {
            $n++;

            return Payment::create([
                'reservation_id' => $r->id, 'customer_id' => $r->customer_id, 'stripe_payment_intent_id' => 'pi_sample_'.Str::lower(Str::random(14)),
                'stripe_payment_method_id' => 'pm_sample_card', 'card_exp_month' => 12, 'card_exp_year' => (int) now()->addYears(3)->format('Y'), 'card_funding' => 'credit',
                'idempotency_key' => "sample-payment-{$n}", ...$attrs,
            ]);
        };
        $paid = fn (Reservation $r, array $card, int $daysAgo) => $pay($r, [
            'purpose' => PaymentPurpose::Booking, 'card_brand' => $card[0], 'card_last4' => $card[1],
            'amount_cents' => $r->total_cents, 'captured_cents' => $r->total_cents, 'status' => PaymentStatus::Succeeded,
            'paid_at' => $daysAgo === 0 ? now()->subMinutes(5) : now()->subDays($daysAgo)->setTime(10, 12),
            'receipt_number' => sprintf('INV-%d-%04d', now()->year, NumberSequence::take('invoice', now()->year, 1)),
        ]);
        $hold = function (Reservation $r, array $card, CarbonInterface $at) use ($pay) {
            $amount = $r->vehicleClass->deposit_cents ?? 25000;
            $payment = $pay($r, ['purpose' => PaymentPurpose::DepositHold, 'card_brand' => $card[0], 'card_last4' => $card[1],
                'amount_cents' => $amount, 'capture_method' => 'manual', 'status' => PaymentStatus::RequiresCapture, 'capture_before' => $at->copy()->addDays(7)]);
            Deposit::create(['reservation_id' => $r->id, 'payment_id' => $payment->id, 'amount_cents' => $amount, 'status' => DepositStatus::Held,
                'held_at' => $at, 'expires_at' => $at->copy()->addDays(7)]);
        };

        foreach (Customer::whereIn('email', array_keys($cards))->get() as $customer) {
            foreach ($customer->reservations()->orderBy('pickup_at')->get() as $i => $reservation) {
                $paid($reservation, $cards[$customer->email], match (true) {
                    $customer->email === 'priya.n@example.com' => 0, // booked today: "Taken today"
                    $reservation->pickup_at->isPast() => 8,
                    default => 1,
                });
            }
        }
        // Dana's returned trip (sampleInspections): deposit still on hold, damage found → decide.
        $dana = Customer::where('email', 'dana.w@example.com')->firstOrFail();
        $returned = $dana->reservations()->where('status', ReservationStatus::Returned)->first();
        if ($returned !== null) {
            $hold($returned, $cards['dana.w@example.com'], $returned->pickup_at->copy());
        }
        // Marcus: a card that declined an extra-day payment.
        $marcus = Customer::where('email', 'marcus.lee@example.com')->firstOrFail()->reservations()->firstOrFail();
        $pay($marcus, ['purpose' => PaymentPurpose::Extension, 'card_brand' => 'visa', 'card_last4' => '0341', 'amount_cents' => 13900,
            'status' => PaymentStatus::RequiresPaymentMethod, 'failure_code' => 'card_declined', 'failure_message' => 'Your card was declined.']);

        // Lena: cancelled a week out, refund to send (amount typed by staff: rule 23 is not approved).
        $lena = Customer::firstOrCreate(['email' => 'lena.gray@example.com'], ['first_name' => 'Lena', 'last_name' => 'Gray', 'phone' => '(850) 555-0144',
            'address_line1' => '55 Example Blvd', 'city' => 'Destin', 'state' => 'FL', 'zip' => '32541']);
        $class = VehicleClass::query()->where('slug', 'sedan')->first() ?? VehicleClass::query()->firstOrFail();
        $pickup = now()->addDays(9)->setTime(10, 0);
        $cancelled = Reservation::factory()->create([
            'number' => 'CR-'.NumberSequence::take('reservation', null, 10001), 'customer_id' => $lena->id, 'vehicle_class_id' => $class->id,
            'pickup_at' => $pickup, 'return_at' => $pickup->copy()->addDays(2), 'billable_days' => 2, 'daily_rate_cents' => $class->daily_rate_cents,
            'subtotal_cents' => $class->daily_rate_cents * 2, 'total_cents' => $class->daily_rate_cents * 2, 'paid_cents' => $class->daily_rate_cents * 2,
            'balance_cents' => 0, 'confirmed_at' => now()->subDays(4), 'status' => ReservationStatus::Cancelled, 'cancelled_at' => now()->subDay(),
            'cancellation_reason' => 'Plans changed',
        ]);
        $payment = $paid($cancelled, ['visa', '4242'], 4);
        Refund::create(['payment_id' => $payment->id, 'reservation_id' => $cancelled->id, 'amount_cents' => $payment->captured_cents,
            'reason' => RefundReason::Cancellation, 'note' => 'Cancelled 9 days before pickup', 'status' => RefundStatus::Pending]);
        // Priya's booking also has a hold placed ahead of pickup.
        $priya = Customer::where('email', 'priya.n@example.com')->firstOrFail()->reservations()->firstOrFail();
        $hold($priya, $cards['priya.n@example.com'], now()->subHours(2));
    }

    /**
     * Fictional customers with paid bookings and drivers waiting for approval (example.com
     * addresses, drawn "SAMPLE" license cards). Runs once: skipped when sample customers exist.
     */
    private function sampleCustomers(): void
    {
        if (Customer::where('email', 'priya.n@example.com')->exists()) {
            return;
        }
        $classes = VehicleClass::pluck('id', 'slug');
        $vault = app(LicenseVault::class);
        $people = [
            ['Priya', 'Natarajan', 'priya.n@example.com', '(850) 555-0187', 'suv', 0, DriverApprovalStatus::Pending, '1994-03-12'],
            ['Marcus', 'Lee', 'marcus.lee@example.com', '(850) 555-0119', 'full-size-suv', 2, DriverApprovalStatus::Pending, '1987-11-02'],
            ['Dana', 'Whitfield', 'dana.w@example.com', '(850) 555-0163', 'sedan', 5, DriverApprovalStatus::Approved, '1979-06-25'],
        ];
        foreach ($people as $i => [$first, $last, $email, $phone, $slug, $inDays, $status, $dob]) {
            $customer = Customer::create(['first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => $phone,
                'address_line1' => (200 + $i * 12).' Example Ave', 'city' => 'Fort Walton Beach', 'state' => 'FL', 'zip' => '32548', 'notes' => $i === 0 ? 'Asked for a child seat by phone. Wants an early pickup if the car is ready.' : null]);
            $pickup = now()->addDays($inDays)->setTime(13, 30);
            $class = VehicleClass::query()->findOrFail((int) ($classes[$slug] ?? $classes->first()));
            $subtotal = $class->daily_rate_cents * 4;
            $reservation = Reservation::factory()->create([
                'number' => 'CR-'.NumberSequence::take('reservation', null, 10001), 'customer_id' => $customer->id,
                'vehicle_class_id' => $class->id, 'pickup_at' => $pickup, 'return_at' => $pickup->copy()->addDays(4),
                'vehicle_id' => $i === 2 ? Vehicle::where('vehicle_class_id', $class->id)->value('id') : null,
                'billable_days' => 4, 'daily_rate_cents' => $class->daily_rate_cents, 'subtotal_cents' => $subtotal,
                'total_cents' => $subtotal, 'paid_cents' => $subtotal, 'balance_cents' => 0, 'confirmed_at' => now()->subDay(),
            ]);
            $driver = Driver::create(['customer_id' => $customer->id, 'first_name' => $first, 'last_name' => $last, 'email' => $email,
                'date_of_birth' => $dob, 'license_state' => 'Florida', 'license_expires_on' => now()->addYears(3)->toDateString(),
                'approval_status' => $status, 'reviewed_at' => $status === DriverApprovalStatus::Approved ? now()->subHours(3) : null]);
            $reservation->drivers()->attach($driver->id, ['role' => 'primary', 'fee_cents' => 0]);
            $vault->storeForDriver($this->sampleLicense("{$first} {$last}", $dob), $driver, LicenseSide::Front);
        }
    }

    /**
     * Agreements in each state the list shows: not sent (Priya), sent and opened but not
     * signed (Marcus), signed online with a drawn sample signature (Dana).
     */
    /** Fictional home addresses and license numbers, so the demo agreement shows every field. */
    private function sampleIdDetails(): void
    {
        Customer::query()->whereNull('address_line1')->each(fn (Customer $c) => $c->update(['address_line1' => (300 + $c->id).' Sample Rd']));
        Driver::query()->whereNull('license_number')->each(fn (Driver $d) => $d->setLicenseNumber(sprintf('D000-000-00-%03d-0', $d->id)));
    }

    private function sampleAgreements(): void
    {
        if (Agreement::query()->exists()) {
            return;
        }
        config(['queue.default' => 'sync']); // build the signed PDF now
        $prepare = app(PrepareAgreement::class);
        foreach (Customer::whereIn('email', ['priya.n@example.com', 'marcus.lee@example.com', 'dana.w@example.com'])->get() as $customer) {
            $reservation = $customer->reservations()->firstOrFail();
            $agreement = $prepare->run($reservation);
            $agreement->forceFill(['created_at' => $reservation->confirmed_at])->saveQuietly();
            match ($customer->email) {
                'marcus.lee@example.com' => $agreement->update(['sent_via' => 'email', 'sent_at' => now()->subHours(20), 'opened_at' => now()->subHours(6)]),
                'dana.w@example.com' => $this->signSample($agreement, $customer),
                default => null,
            };
        }
    }

    private function signSample(Agreement $agreement, Customer $customer): void
    {
        $agreement->update(['sent_via' => 'email', 'sent_at' => now()->subHours(22)]);
        $template = $agreement->template;
        $png = $this->sampleSignature();

        app(SignAgreement::class)->run($agreement, new SignatureCapture(
            signerName: $customer->fullName(),
            initials: mb_substr($customer->first_name, 0, 1).mb_substr($customer->last_name, 0, 1),
            initialedAt: collect($template->terms())->mapWithKeys(fn ($t) => ['term_'.$t['number'] => now()->subMinutes(5)->toIso8601String()])->all(),
            acknowledged: array_keys($template->acknowledgements()),
            imageDataUrl: $png,
            ip: '203.0.113.20',
            userAgent: 'Sample data',
        ), SignatureChannel::Online);
    }

    /**
     * Inspections in each state the list shows: pickups to do (Priya gets a car so it can be
     * started), and a finished earlier trip of Dana's with a new scratch ("Damage to review").
     * Photos reuse the fleet pictures. Signed by a sample staff member who can not log in.
     */
    private function sampleInspections(): void
    {
        if (Inspection::query()->exists()) {
            return;
        }
        config(['queue.default' => 'sync']);
        $schedule = app(ScheduleInspection::class);
        $customers = Customer::whereIn('email', ['priya.n@example.com', 'marcus.lee@example.com', 'dana.w@example.com'])->get()->keyBy('email');
        foreach ($customers as $customer) {
            $schedule->run($customer->reservations()->firstOrFail(), InspectionType::Pickup);
        }
        $priya = $customers['priya.n@example.com']->reservations()->firstOrFail();
        $priya->update(['vehicle_id' => Vehicle::where('vehicle_class_id', $priya->vehicle_class_id)->where('status', VehicleStatus::Available)->value('id')]);
        $priya->inspection(InspectionType::Pickup)?->update(['vehicle_id' => $priya->vehicle_id]);

        $this->call(RolesAndPermissionsSeeder::class); // idempotent: the sample staff member needs a role
        $staff = User::firstOrCreate(['email' => 'mike.d@example.com'], ['name' => 'Mike D.', 'password' => Str::password(40), 'is_active' => false]);
        $staff->assignRole(StaffRole::CounterStaff->value);

        // Dana's earlier trip: out three days ago, back this morning with a scratch.
        $dana = $customers['dana.w@example.com'];
        $vehicle = Vehicle::where('status', VehicleStatus::Available)->whereHas('photos')->firstOrFail();
        $class = $vehicle->vehicleClass;
        $pickupAt = now()->subDays(3)->setTime(9, 0);
        $trip = Reservation::factory()->create([
            'number' => 'CR-'.NumberSequence::take('reservation', null, 10001), 'customer_id' => $dana->id,
            'vehicle_class_id' => $class->id, 'vehicle_id' => $vehicle->id, 'pickup_at' => $pickupAt, 'return_at' => now()->setTime(9, 0),
            'billable_days' => 3, 'daily_rate_cents' => $class->daily_rate_cents, 'subtotal_cents' => $class->daily_rate_cents * 3,
            'total_cents' => $class->daily_rate_cents * 3, 'paid_cents' => $class->daily_rate_cents * 3, 'balance_cents' => 0, 'confirmed_at' => $pickupAt->copy()->subDays(5),
        ]);
        $trip->drivers()->attach($dana->drivers()->firstOrFail()->id, ['role' => 'primary', 'fee_cents' => 0]);
        $this->signSample(app(PrepareAgreement::class)->run($trip), $dana);

        $photo = (string) Storage::disk('public')->get($vehicle->photos()->firstOrFail()->path);
        $frozen = Carbon::getTestNow();
        $steps = app(RecordInspectionStep::class);
        foreach ([InspectionType::Pickup, InspectionType::Return] as $type) {
            $this->travelTo($type === InspectionType::Pickup ? $pickupAt : now()->setTime(8, 40));
            $inspection = app(StartInspection::class)->run($trip->refresh(), $type, $staff);
            foreach (PhotoAngle::required() as $angle) {
                $steps->addPhoto($inspection, $angle, $photo);
            }
            $steps->photosDone($inspection);
            $steps->milesAndFuel($inspection, $vehicle->odometer + ($type === InspectionType::Pickup ? 0 : 412), $type === InspectionType::Pickup ? 8 : 6);
            $steps->checks($inspection, true);
            if ($type === InspectionType::Return) {
                foreach (PhotoAngle::required() as $angle) {
                    $steps->compare($inspection, $angle, $angle === PhotoAngle::PassengerSide ? 'new_damage' : 'same');
                }
                $steps->addDamage($inspection, 'right', 48, 78, 'scratch', 'About 4 in. on the passenger door', $photo);
            }
            $steps->damageDone($inspection, true);
            app(CompleteInspection::class)->run($inspection->refresh(), $dana->fullName(), $this->sampleSignature(), $staff, '203.0.113.20', 'Sample data');
            $this->travelBack($frozen);
        }
    }

    private function travelTo(\DateTimeInterface $at): void
    {
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow($at);
    }

    private function travelBack(?\DateTimeInterface $frozen): void
    {
        Carbon::setTestNow($frozen);
        CarbonImmutable::setTestNow($frozen);
    }

    /** A drawn wavy line, clearly not anyone's real signature. */
    private function sampleSignature(): string
    {
        $img = imagecreatetruecolor(600, 200);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, (int) imagecolorallocatealpha($img, 255, 255, 255, 127));
        $ink = (int) imagecolorallocate($img, 11, 27, 51);
        imagesetthickness($img, 4);
        for ($x = 40; $x < 520; $x += 12) {
            imageline($img, $x, 110 + (int) (28 * sin($x / 22)), $x + 12, 110 + (int) (28 * sin(($x + 12) / 22)), $ink);
        }
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** A drawn card clearly marked as a sample — never a real license. */
    private function sampleLicense(string $name, string $dob): string
    {
        $img = ImageManager::gd()->create(1000, 630)->fill('#d6ecf0');
        $img->drawRectangle(0, 0, fn ($r) => $r->size(1000, 90)->background('#071c3d'));
        $img->drawRectangle(40, 140, fn ($r) => $r->size(260, 320)->background('#a0b4be'));
        $img->text('SAMPLE ONLY - NOT A REAL LICENSE', 30, 55, fn ($f) => $f->color('#ffffff')->size(28));
        foreach (['NAME: '.mb_strtoupper($name), 'DOB: '.$dob, 'STATE: FL (FICTIONAL)'] as $i => $line) {
            $img->text($line, 340, 190 + $i * 60, fn ($f) => $f->color('#071c3d')->size(26));
        }

        return (string) $img->toJpeg(85);
    }

    /**
     * Sample answers to every business rule so the whole booking and payment flow
     * can be tried. Each stays "Needs client approval"; production gets the owner's
     * real values in the admin. Values already set are never overwritten.
     */
    private function samplePolicies(): void
    {
        $values = [
            'drivers.min_age' => 21,
            'drivers.under_25_surcharge_enabled' => true, 'drivers.under_25_surcharge' => 1500, 'drivers.under_25_surcharge_per' => 'day',
            'drivers.additional_driver_fee' => 1000, 'drivers.additional_driver_fee_per' => 'day', 'drivers.max_additional_drivers' => 2,
            'drivers.license_image_retention_days' => 90,
            'drivers.approval_deadline_hours' => 24,
            'drivers.unapproved_at_pickup' => 'A driver who is not approved by pickup cannot drive. The booking stays open for the approved drivers.',
            'drivers.rejected_driver_refund' => 'full',
            'money.deposit_timing' => 'at_pickup', 'money.long_rental_deposit' => 'renew_hold', 'money.deposit_release_hours' => 48,
            'money.payment_options' => ['card', 'debit', 'apple_pay', 'google_pay'],
            'money.insurance_requirement' => 'Renters need personal auto insurance that covers rental cars, or must buy coverage at the counter.',
            'trip.miles_per_day' => 200, 'trip.overage_fee_per_mile' => 25,
            'trip.fuel_rule' => 'return_same_level', 'trip.refuel_fee_per_eighth' => 1500,
            'trip.late_grace_minutes' => 30, 'trip.late_fee' => 1500, 'trip.late_fee_per' => 'hour',
            'trip.damage_cleaning_wording' => 'Damage beyond normal wear and excessive sand or smoke cleaning are charged with photos and a receipt.',
            'trip.cleaning_fee' => 7500,
            'trip.prohibited_uses' => 'As in the rental agreement (term 2): no paid rides, racing, leaving the U.S. without permission, unlisted drivers, breaking the law, drunk or drugged driving, pushing or towing, keys left in the car, driving with warning lights on, hazardous cargo, overloading, low clearance or off-road driving, or unsecured cargo. No subrenting.',
            'trip.after_hours_returns' => false,
            'trip.min_rental_days' => 1, 'trip.max_rental_days' => 30, 'trip.turnaround_buffer_minutes' => 60,
            'booking.free_cancellation_hours' => 48, 'booking.late_cancellation_refund_percent' => 50,
            'booking.cancellation_wording' => 'Free cancellation up to 48 hours before pickup. After that, 50% of the rental is refunded.',
            'booking.agreement_signing' => 'either',
            'booking.delivery_notice_hours' => 24, 'booking.delivery_window_minutes' => 60, 'booking.delivery_hours' => '8:00 AM – 6:00 PM',
            'booking.delivery_after_hours_fee' => 2500, 'booking.delivery_late_change_fee' => 2500, 'booking.delivery_wait_minutes' => 15,
            'business.email' => 'bookings@example.com',
            'system.counter_staff_can_refund' => false,
        ];
        foreach ($values as $key => $value) {
            Setting::where('key', $key)->whereNull('value')->update(['value' => json_encode($value), 'status' => SettingStatus::NeedsClientApproval]);
        }

        // Rules kept on their own screens: deposits, extras prices, taxes and fees, delivery prices, hours.
        foreach (['sedan' => 20000, 'suv' => 25000, 'minivan' => 25000, 'full-size-suv' => 30000, 'convertible' => 30000, 'jeep' => 30000] as $slug => $cents) {
            VehicleClass::where('slug', $slug)->whereNull('deposit_cents')->update(['deposit_cents' => $cents]);
        }
        foreach (['infant-car-seat' => [1200, AddonPricingModel::PerDay], 'booster-seat' => [900, AddonPricingModel::PerDay], 'beach-umbrella' => [2500, AddonPricingModel::PerTrip],
            'beach-chairs-pair' => [2000, AddonPricingModel::PerTrip], 'cooler' => [1500, AddonPricingModel::PerTrip]] as $slug => [$cents, $model]) {
            Addon::where('slug', $slug)->whereNull('price_cents')->update(['price_cents' => $cents, 'pricing_model' => $model]);
        }
        if (! TaxRate::exists()) {
            TaxRate::create(['name' => 'Sample sales tax', 'rate_bps' => 700, 'applies_to' => null, 'is_active' => true]);
        }
        Fee::firstOrCreate(['key' => 'rental_surcharge_per_day'], ['label' => 'Rental surcharge', 'amount_cents' => 200, 'per' => FeePer::Day, 'taxable' => false, 'is_active' => true]);
        foreach (['Zone 1' => 2500, 'Zone 2' => 4000, 'Zone 3' => 6000] as $zone => $cents) {
            DeliveryZone::where('name', $zone)->whereNull('delivery_fee_cents')->update(['delivery_fee_cents' => $cents, 'collection_fee_cents' => $cents]);
        }
        Location::where('type', LocationType::Airport)->whereNull('delivery_fee_cents')->update(['delivery_fee_cents' => 3500, 'collection_fee_cents' => 3500]);
        if (! BusinessHour::exists()) {
            foreach (range(0, 6) as $day) {
                BusinessHour::create(['weekday' => $day, 'opens_at' => $day === 0 ? '10:00' : '08:00', 'closes_at' => $day === 0 ? '16:00' : '18:00', 'is_closed' => false]);
            }
        }
        foreach (['money.deposit_amounts', 'money.taxes_and_fees', 'booking.addon_prices', 'booking.delivery_zones', 'trip.pickup_return_hours'] as $key) {
            Setting::where('key', $key)->where('status', '!=', SettingStatus::Approved)->update(['status' => SettingStatus::NeedsClientApproval]);
        }
        Policy::flush();
    }

    private function places(): void
    {
        $office = ZipCode::find('32548');

        $places = [
            ['type' => LocationType::Office, 'name' => 'Our office · 43 Beal Pkwy SE', 'address_line1' => '43 Beal Pkwy SE', 'city' => 'Fort Walton Beach', 'zip' => '32548',
                'latitude' => $office?->latitude, 'longitude' => $office?->longitude, 'fee_type' => LocationFeeType::Free, 'delivery_fee_cents' => 0, 'collection_fee_cents' => 0, 'sort' => 1],
            ['type' => LocationType::Airport, 'name' => 'Destin–Fort Walton Beach Airport (VPS)', 'city' => 'Valparaiso', 'zip' => '32580', 'fee_type' => LocationFeeType::Flat,
                'instructions' => 'Curbside at departures', 'sort' => 2],
            ['type' => LocationType::Hotel, 'name' => 'Hotel or resort', 'fee_type' => LocationFeeType::Zone, 'sort' => 3],
            ['type' => LocationType::Address, 'name' => 'Any address (home, rental, office)', 'fee_type' => LocationFeeType::Zone, 'sort' => 4],
            ['type' => LocationType::QuoteOnly, 'name' => 'Other airports (ECP, PNS)', 'fee_type' => LocationFeeType::Quote, 'shown_online' => false, 'sort' => 5],
        ];
        foreach ($places as $p) {
            Location::firstOrCreate(['name' => $p['name']], $p);
        }

        $zones = [
            ['name' => 'Zone 1', 'areas' => 'Fort Walton Beach, Okaloosa Island, Shalimar', 'min_miles' => 0, 'max_miles' => 5, 'sort' => 1],
            ['name' => 'Zone 2', 'areas' => 'Destin, Mary Esther, Hurlburt Field area', 'min_miles' => 5, 'max_miles' => 15, 'sort' => 2],
            ['name' => 'Zone 3', 'areas' => 'Niceville, Navarre, Miramar Beach', 'min_miles' => 15, 'max_miles' => 25, 'sort' => 3],
            ['name' => 'Outside zones', 'areas' => 'Anywhere else in Florida', 'min_miles' => 25, 'max_miles' => null, 'quote_only' => true, 'sort' => 4],
        ];
        foreach ($zones as $z) {
            DeliveryZone::firstOrCreate(['name' => $z['name']], $z);
        }
    }

    private function fleet(): void
    {
        $types = [
            'sedan' => ['Sedan', 5, 2, 7900], 'suv' => ['SUV', 5, 3, 8900], 'minivan' => ['Minivan', 8, 4, 12900],
            'full-size-suv' => ['Full-size SUV', 8, 4, 16900], 'convertible' => ['Convertible', 4, 1, 14900], 'jeep' => ['Jeep', 4, 2, 13900],
        ];
        $sort = 0;
        foreach ($types as $slug => [$name, $seats, $bags, $rate]) {
            VehicleClass::firstOrCreate(['slug' => $slug], [
                'name' => $name, 'seats' => $seats, 'bags' => $bags, 'doors' => 4, 'daily_rate_cents' => $rate, 'sort' => ++$sort,
            ]);
        }

        // Fictional units; VINs are made up and do not decode to real cars.
        $cars = [
            ['CRR-201', 'minivan', 2024, 'Toyota', 'Sienna', 'Silver', 8, 'sienna', VehicleStatus::Available],
            ['CRR-202', 'sedan', 2023, 'Toyota', 'Camry', 'Silver', 5, 'camry', VehicleStatus::Available],
            ['CRR-203', 'full-size-suv', 2024, 'Chevrolet', 'Tahoe', 'Black', 8, 'tahoe', VehicleStatus::Available],
            ['CRR-204', 'jeep', 2023, 'Jeep', 'Wrangler', 'White', 4, 'wrangler', VehicleStatus::OutOfService],
            ['CRR-205', 'convertible', 2024, 'Ford', 'Mustang', 'Blue', 4, 'mustang', VehicleStatus::Available],
            ['CRR-206', 'suv', 2023, 'Nissan', 'Rogue', 'White', 5, 'rogue', VehicleStatus::Available],
            ['CRR-207', 'minivan', 2023, 'Toyota', 'Sienna', 'Silver', 8, 'sienna', VehicleStatus::Maintenance],
            ['CRR-208', 'sedan', 2024, 'Toyota', 'Camry', 'Silver', 5, 'camry', VehicleStatus::Available],
        ];

        foreach ($cars as $i => [$unit, $class, $year, $make, $model, $color, $seats, $photo, $status]) {
            $car = Vehicle::firstOrCreate(['unit_number' => $unit], [
                'vehicle_class_id' => VehicleClass::where('slug', $class)->value('id'), 'vin' => sprintf('1CRRDEMVEH%07d', $i + 1),
                'plate' => sprintf('CRR %03d', 101 + $i), 'year' => $year, 'make' => $make, 'model' => $model,
                'color' => $color, 'seats' => $seats, 'odometer' => 12000 + $i * 3150, 'status' => VehicleStatus::Available,
                'tank_gallons' => 18, 'acquired_on' => now()->subYears(1)->startOfYear(),
            ]);

            if ($car->wasRecentlyCreated) {
                $car->photos()->create([
                    'path' => WebpImage::store(database_path("seeders/demo/vehicles/{$photo}.jpg"), 'public', 'vehicles'),
                    'alt' => "{$year} {$make} {$model}", 'is_primary' => true,
                ]);
                $car->costs()->create(['type' => VehicleCostType::Service, 'amount_cents' => 8900, 'incurred_on' => now()->subWeeks(3 + $i),
                    'odometer' => $car->odometer - 400, 'notes' => 'Oil change and tire rotation', 'vendor' => 'Sample Auto Care']);
                if ($status === VehicleStatus::Maintenance) {
                    $car->update(['status' => $status]);
                    $car->blocks()->create(['starts_at' => now()->subDay(), 'reason' => 'Oil change']);
                } elseif ($status !== VehicleStatus::Available) {
                    $car->update(['status' => $status]);
                }
            }
        }
    }

    private function extras(): void
    {
        $extras = [
            ['Infant car seat', 'For babies up to 22 lb', 'child', 'coral', 6, 2],
            ['Booster seat', 'Ages 4 and up', 'child', 'gold', 8, 0],
            ['Beach umbrella', '7 ft, with sand anchor', 'umbrella', 'teal', 12, 0],
            ['Beach chairs (pair)', 'Low folding chairs', 'chair', 'indigo', 10, 0],
            ['Cooler', '48 quart, on wheels', 'cooler', 'red', 5, 0],
        ];

        foreach ($extras as $sort => [$name, $desc, $icon, $tone, $units, $damaged]) {
            $addon = Addon::firstOrCreate(['slug' => str($name)->slug()->value()], [
                'name' => $name, 'description' => $desc, 'icon' => $icon, 'tone' => $tone, 'sort' => $sort, 'max_per_reservation' => 2,
            ]);
            if ($addon->wasRecentlyCreated) {
                for ($n = 1; $n <= $units; $n++) {
                    $addon->units()->create([
                        'label' => "#{$n}",
                        'status' => $n <= $damaged ? AddonUnitStatus::Damaged : AddonUnitStatus::Available,
                        'expires_on' => $icon === 'child' ? now()->addYears(3)->startOfMonth() : null,
                    ]);
                }
            }
        }
    }

    /** Fictional insurance for the sample renters (example.com only): required before signing and pickup. */
    private function sampleInsurance(): void
    {
        Customer::where('email', 'like', '%@example.com')->whereNull('insurance_company')->get()
            ->each(fn (Customer $c) => $c->update([
                'insurance_company' => 'Sample Mutual',
                'insurance_policy_number' => 'SM-'.str_pad((string) (100000 + $c->id), 6, '0', STR_PAD_LEFT).'-00',
                'insurance_expires' => now()->addYear()->toDateString(),
            ]));
    }
}
