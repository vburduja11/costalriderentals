<?php

namespace Database\Seeders;

use App\Domain\Booking\LineKind;
use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\DepositStatus;
use App\Enums\DriverApprovalStatus;
use App\Enums\LocationType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffRole;
use App\Models\Customer;
use App\Models\Deposit;
use App\Models\Driver;
use App\Models\Location;
use App\Models\NumberSequence;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data for the Playwright QA suite (tests/e2e). Runs only on a database whose name ends in
 * "_test": the demo data, an owner and a counter-staff login with known test passwords, and
 * bookings in every status, unpaid / partly paid / paid, split card + cash payments, and
 * delivery to the airport, a hotel and an address. All people and cards are fictional.
 */
final class QaSeeder extends Seeder
{
    public const OWNER_EMAIL = 'qa.owner@example.com';

    public const STAFF_EMAIL = 'qa.staff@example.com';

    public const PASSWORD = 'qa-Password-2026!';

    private int $payments = 0;

    public function run(): void
    {
        $database = (string) DB::connection()->getDatabaseName();
        if (app()->isProduction() || ! str_ends_with($database, '_test')) {
            throw new RuntimeException("The QA seeder only runs on a *_test database (this is {$database}).");
        }

        // Stripe idempotency keys contain our ids (res:{id}:booking:1, deposit-capture-{id},
        // refund-{id}, customer:{id}). A fresh QA database would reuse ids from an earlier run,
        // and Stripe would answer with that run's object, so every run, seeded rows included,
        // starts from ids no earlier run has used.
        foreach (['reservations', 'deposits', 'refunds', 'customers', 'payments'] as $table) {
            DB::statement("ALTER TABLE {$table} AUTO_INCREMENT = ".(time() - 1_700_000_000));
        }

        $this->call(DatabaseSeeder::class);
        $owner = User::firstOrCreate(['email' => self::OWNER_EMAIL], ['name' => 'Quinn Owner', 'password' => self::PASSWORD, 'is_active' => true]);
        $owner->syncRoles([StaffRole::Owner->value]);
        $staff = User::firstOrCreate(['email' => self::STAFF_EMAIL], ['name' => 'Sam Staff', 'password' => self::PASSWORD, 'is_active' => true]);
        $staff->syncRoles([StaffRole::CounterStaff->value]);

        $this->call(DemoSeeder::class); // with an owner present it also approves every rule for the demo

        // The counter takes cash in the QA run, so "Record cash payment" can be tested (the client decides this rule for real).
        Setting::where('key', 'money.cash_enabled')->update(['value' => json_encode(true), 'status' => SettingStatus::Approved, 'approved_by' => $owner->id, 'approved_at' => now()]);
        Policy::flush();

        $this->bookings($staff);
    }

    private function bookings(User $staff): void
    {
        if (Customer::where('email', 'qa.pending@example.com')->exists()) {
            return;
        }
        $airport = Location::where('type', LocationType::Airport)->firstOrFail();
        $hotel = Location::where('type', LocationType::Hotel)->firstOrFail();
        $address = Location::where('type', LocationType::Address)->firstOrFail();
        $office = Location::where('type', LocationType::Office)->firstOrFail();
        $soon = now()->addDays(3)->setTime(10, 0);

        // Phone booking, nothing paid yet.
        $this->make('Pat', 'Pending', 'qa.pending@example.com', 'CRR-202', $soon, $soon->copy()->addDays(2),
            ['status' => ReservationStatus::PendingPayment, 'paid_cents' => 0, 'confirmed_at' => null, 'payment_expires_at' => now()->addDay()]);

        // Partly paid: one card payment, then cash at the counter (split payments).
        $partial = $this->make('Parker', 'Split', 'qa.partial@example.com', 'CRR-203', $soon->copy()->addDay(), $soon->copy()->addDays(4));
        $half = intdiv($partial->total_cents, 2);
        $this->card($partial, $half, 'visa', '4242');
        $this->cash($partial, 5000, $staff);
        $partial->update(['paid_cents' => $half + 5000, 'balance_cents' => $partial->total_cents - $half - 5000]);

        // Delivery to the airport, collected from a hotel (different return place); paid in full.
        $airportTrip = $this->make('Avery', 'Airport', 'qa.airport@example.com', 'CRR-204', $soon->copy()->addDays(2), $soon->copy()->addDays(6), [
            'pickup_location_id' => $airport->id, 'return_location_id' => $hotel->id,
            'return_address' => ['line1' => '1 Sample Resort Dr, Destin', 'zip' => '32541'],
        ], delivery: 4500);
        $this->card($airportTrip, $airportTrip->total_cents, 'mastercard', '4444');

        // Delivery to a hotel and back to a home address; unpaid balance on a confirmed booking.
        $this->make('Harper', 'Hotel', 'qa.hotel@example.com', 'CRR-206', $soon->copy()->addDays(5), $soon->copy()->addDays(8), [
            'pickup_location_id' => $hotel->id, 'pickup_address' => ['line1' => '500 Sample Beach Blvd, Fort Walton Beach', 'zip' => '32548'],
            'return_location_id' => $address->id, 'return_address' => ['line1' => '12 Sample Lane, Destin', 'zip' => '32541'],
            'paid_cents' => 0,
        ], delivery: 3500);

        // Finished trips and a no-show.
        $closed = $this->make('Casey', 'Closed', 'qa.closed@example.com', 'CRR-207', now()->subDays(10)->setTime(9, 0), now()->subDays(7)->setTime(9, 0), [
            'status' => ReservationStatus::Closed, 'pickup_location_id' => $office->id, 'checked_out_at' => now()->subDays(10)->setTime(9, 15), 'checked_in_at' => now()->subDays(7)->setTime(8, 50),
        ]);
        $this->card($closed, $closed->total_cents, 'visa', '4242');
        // Its $300 deposit: $45 kept for fuel, the rest released (additional-charges invoice + release notice).
        $closed->lines()->create(['kind' => LineKind::Fuel, 'description' => 'Refuel · 3/8 tank', 'quantity' => 3, 'unit_cents' => 1500, 'amount_cents' => 4500, 'taxable' => false, 'sort' => 5]);
        $hold = $this->card($closed, 30000, 'visa', '4242');
        $hold->update(['purpose' => PaymentPurpose::DepositHold, 'capture_method' => 'manual', 'captured_cents' => 4500, 'is_deposit_card' => true]);
        Deposit::create(['reservation_id' => $closed->id, 'payment_id' => $hold->id, 'amount_cents' => 30000, 'status' => DepositStatus::PartiallyCaptured,
            'captured_cents' => 4500, 'released_cents' => 25500, 'note' => 'Fuel 3/8 tank short', 'held_at' => now()->subDays(10)->setTime(9, 10), 'settled_at' => now()->subDays(7)->setTime(10, 0)]);
        $noShow = $this->make('Noel', 'Noshow', 'qa.noshow@example.com', 'CRR-201', now()->subDays(2)->setTime(11, 0), now()->addDay()->setTime(11, 0),
            ['status' => ReservationStatus::NoShow]);
        $this->card($noShow, $noShow->total_cents, 'visa', '4242');
    }

    /** @param  array<string, mixed>  $extra */
    private function make(string $first, string $last, string $email, string $unit, CarbonInterface $pickup, CarbonInterface $return, array $extra = [], int $delivery = 0): Reservation
    {
        $customer = Customer::create(['first_name' => $first, 'last_name' => $last, 'email' => $email, 'phone' => '(850) 555-01'.random_int(10, 99),
            'address_line1' => '100 Sample St', 'city' => 'Fort Walton Beach', 'state' => 'FL', 'zip' => '32548',
            'insurance_company' => 'Sample Mutual', 'insurance_policy_number' => 'QA-'.Str::upper(Str::random(6)), 'insurance_expires' => now()->addYear()->toDateString()]);
        $car = Vehicle::where('unit_number', $unit)->firstOrFail();
        $days = max(1, (int) ceil($pickup->diffInHours($return) / 24));
        $rate = $car->vehicleClass->daily_rate_cents;
        $rental = $rate * $days;
        $total = $rental + $delivery;
        $paid = $extra['paid_cents'] ?? $total;

        $r = Reservation::factory()->create([
            'number' => 'CR-'.NumberSequence::take('reservation', null, 10001), 'customer_id' => $customer->id,
            'vehicle_class_id' => $car->vehicle_class_id, 'vehicle_id' => $car->id, 'pickup_at' => $pickup, 'return_at' => $return,
            'billable_days' => $days, 'daily_rate_cents' => $rate, 'subtotal_cents' => $total, 'total_cents' => $total,
            'confirmed_at' => now()->subDays(2), ...$extra, 'paid_cents' => $paid, 'balance_cents' => $total - $paid,
        ]);
        $r->lines()->create(['kind' => 'rental', 'description' => $car->vehicleClass->name.' · '.$days.' days × $'.number_format($rate / 100, 2),
            'quantity' => $days, 'unit_cents' => $rate, 'amount_cents' => $rental, 'taxable' => true, 'sort' => 0]);
        if ($delivery > 0) {
            $r->lines()->create(['kind' => 'delivery', 'description' => 'Delivery and collection', 'quantity' => 1, 'unit_cents' => $delivery, 'amount_cents' => $delivery, 'taxable' => false, 'sort' => 1]);
        }
        $driver = Driver::create(['customer_id' => $customer->id, 'first_name' => $first, 'last_name' => $last, 'email' => $email, 'date_of_birth' => '1990-04-02',
            'license_state' => 'Florida', 'license_expires_on' => now()->addYears(3)->toDateString(), 'approval_status' => DriverApprovalStatus::Approved, 'reviewed_at' => now()->subDay()]);
        $driver->setLicenseNumber(sprintf('Q000-000-00-%03d-0', $driver->id));
        $r->drivers()->attach($driver->id, ['role' => 'primary', 'fee_cents' => 0]);

        return $r->refresh();
    }

    private function card(Reservation $r, int $cents, string $brand, string $last4): Payment
    {
        $this->payments++;

        return Payment::create([
            'reservation_id' => $r->id, 'customer_id' => $r->customer_id, 'purpose' => PaymentPurpose::Booking,
            'stripe_payment_intent_id' => 'pi_qa_'.Str::lower(Str::random(14)), 'stripe_payment_method_id' => 'pm_qa_card', 'card_saved' => true,
            'card_brand' => $brand, 'card_last4' => $last4, 'card_exp_month' => 12, 'card_exp_year' => (int) now()->addYears(3)->format('Y'), 'card_funding' => 'credit',
            'amount_cents' => $cents, 'captured_cents' => $cents, 'status' => PaymentStatus::Succeeded, 'paid_at' => now()->subDays(2),
            'receipt_number' => sprintf('INV-%d-%04d', now()->year, NumberSequence::take('invoice', now()->year, 1)),
            'idempotency_key' => "qa-payment-{$this->payments}",
        ]);
    }

    private function cash(Reservation $r, int $cents, User $staff): Payment
    {
        $this->payments++;

        return Payment::create([
            'reservation_id' => $r->id, 'customer_id' => $r->customer_id, 'purpose' => PaymentPurpose::Balance, 'method' => PaymentMethod::Cash,
            'received_by' => $staff->id, 'amount_cents' => $cents, 'captured_cents' => $cents, 'status' => PaymentStatus::Succeeded, 'paid_at' => now()->subDay(),
            'receipt_number' => sprintf('INV-%d-%04d', now()->year, NumberSequence::take('invoice', now()->year, 1)),
            'idempotency_key' => "qa-payment-{$this->payments}",
        ]);
    }
}
