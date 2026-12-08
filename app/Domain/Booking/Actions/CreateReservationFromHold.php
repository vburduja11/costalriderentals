<?php

namespace App\Domain\Booking\Actions;

use App\Domain\Booking\HoldExpired;
use App\Domain\Booking\HoldQuote;
use App\Domain\Booking\LineKind;
use App\Domain\Booking\Quote;
use App\Domain\Booking\QuoteLine;
use App\Domain\Settings\Policy;
use App\Enums\DriverApprovalStatus;
use App\Enums\PaymentPlan;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\LicenseImage;
use App\Models\NumberSequence;
use App\Models\Reservation;
use App\Models\ReservationAddon;
use App\Models\ReservationHold;
use App\Models\User;
use Carbon\CarbonInterface;
use LogicException;

/**
 * A live hold with the renter's details becomes a booking waiting for payment (spec I5
 * CreateReservationFromHold). Used by the website checkout and by staff phone bookings, so both
 * price and record drivers the same way. Call inside a transaction holding the hold's row lock.
 */
final class CreateReservationFromHold
{
    public function __construct(
        private readonly HoldQuote $quotes,
        private readonly Policy $policy,
    ) {}

    public function create(ReservationHold $hold, ?PaymentPlan $plan, bool $smsOptIn, ReservationSource $source, ?User $staff, ?CarbonInterface $payBy): Reservation
    {
        if (! $hold->isLive()) {
            throw new HoldExpired('Your vehicle hold expired.');
        }
        $details = $hold->details ?? [];
        if (empty($details['renter']) || empty($details['acknowledged_at'])) {
            throw new LogicException('Finish the drivers and review steps first.');
        }

        $quote = $this->quotes->for($hold);
        if (! $quote->isChargeable()) {
            throw new LogicException($quote->missing()[0] ?? 'Some prices are still to be confirmed.');
        }

        $customer = $this->customerFor((array) $details['renter']);
        $reservation = $this->createReservation($hold, $quote, $customer, $plan, $smsOptIn, $source, $staff, $payBy);
        $this->attachDrivers($reservation, $hold, $customer, $quote);

        $hold->update(['reservation_id' => $reservation->id]);

        return $reservation;
    }

    /**
     * Links the booking to the customer with that email. An existing customer's
     * details are never overwritten from the public form; what was typed is kept
     * on the booking (checkout_details) for staff to compare.
     *
     * @param  array<string, mixed>  $renter
     */
    private function customerFor(array $renter): Customer
    {
        $email = mb_strtolower(trim((string) ($renter['email'] ?? '')));
        if ($email === '') {
            throw new LogicException('The renter needs an email address.');
        }
        $name = preg_split('/\s+/', trim((string) ($renter['full_name'] ?? ''))) ?: [];
        $last = count($name) > 1 ? (string) array_pop($name) : '';

        $address = array_filter([
            'address_line1' => $renter['address_line1'] ?? null,
            'city' => $renter['city'] ?? null,
            'state' => $renter['region'] ?? null,
            'zip' => $renter['zip'] ?? null,
        ], fn ($v) => is_string($v) && trim($v) !== '');

        $insurance = array_filter([
            'insurance_company' => $renter['insurance_company'] ?? null,
            'insurance_policy_number' => $renter['insurance_policy'] ?? null,
            'insurance_expires' => $renter['insurance_expires'] ?? null,
        ], fn ($v) => is_string($v) && trim($v) !== '');
        $insurance = count($insurance) === 3 ? $insurance : [];

        $customer = Customer::firstOrCreate(['email' => $email], [
            'first_name' => mb_substr(implode(' ', $name), 0, 80),
            'last_name' => mb_substr($last, 0, 80),
            'phone' => $renter['phone'] ?? null,
            ...$address,
            ...$insurance,
        ]);

        // A returning renter: the home address they gave this time goes on the agreement.
        // Same for the insurance policy: the current one is what counts after an accident.
        if (! $customer->wasRecentlyCreated && ($address !== [] || $insurance !== [])) {
            $customer->update([...$address, ...$insurance]);
        }

        return $customer;
    }

    private function createReservation(ReservationHold $hold, Quote $quote, Customer $customer, ?PaymentPlan $plan, bool $smsOptIn, ReservationSource $source, ?User $staff, ?CarbonInterface $payBy): Reservation
    {
        $sum = fn (LineKind ...$kinds) => array_sum(array_map(
            fn (QuoteLine $l) => (int) $l->amountCents,
            array_filter($quote->lines, fn (QuoteLine $l) => in_array($l->kind, $kinds, true)),
        ));
        $total = $quote->totalCents();
        $class = $hold->vehicleClass;

        $reservation = Reservation::create([
            'number' => 'CR-'.NumberSequence::take('reservation', null, 10001),
            'customer_id' => $customer->id,
            'vehicle_class_id' => $hold->vehicle_class_id,
            'status' => ReservationStatus::PendingPayment,
            'source' => $source,
            'created_by' => $staff?->id,
            'pickup_at' => $hold->pickup_at,
            'return_at' => $hold->return_at,
            'pickup_location_id' => $hold->pickup_location_id,
            'return_location_id' => $hold->return_location_id ?? $hold->pickup_location_id,
            'pickup_address' => $hold->pickup_address ? ['line1' => $hold->pickup_address, 'zip' => $hold->pickup_zip] : null,
            'return_address' => $hold->return_address ? ['line1' => $hold->return_address, 'zip' => $hold->return_zip] : null,
            'billable_days' => $quote->billableDays,
            'daily_rate_cents' => $class->daily_rate_cents,
            'subtotal_cents' => $sum(LineKind::Rental),
            'addons_cents' => $sum(LineKind::Addon),
            'delivery_fee_cents' => $sum(LineKind::Delivery),
            'collection_fee_cents' => $sum(LineKind::Collection),
            'fees_cents' => $sum(LineKind::Surcharge, LineKind::Underage, LineKind::AdditionalDriver),
            'tax_cents' => $sum(LineKind::Tax),
            'discount_cents' => $sum(LineKind::Discount),
            'total_cents' => $total,
            'balance_cents' => $total,
            'deposit_cents' => (int) ($class->deposit_cents ?? 0),
            'miles_allowed' => is_numeric($miles = $this->policy->value('trip.miles_per_day')) ? (int) $miles * $quote->billableDays : null,
            'payment_plan' => $plan,
            'payment_expires_at' => $payBy,
            'checkout_details' => $hold->details,
            'sms_opt_in' => $smsOptIn,
            'policy_snapshot' => $this->policySnapshot(),
        ]);

        foreach ($quote->lines as $i => $line) {
            $reservation->lines()->create([
                'kind' => $line->kind, 'description' => $line->description, 'quantity' => $line->quantity,
                'unit_cents' => $line->unitCents, 'amount_cents' => (int) $line->amountCents,
                'taxable' => $line->taxable, 'addon_id' => $line->addonId, 'sort' => $i,
            ]);
            if ($line->kind === LineKind::Addon && $line->addonId !== null) {
                ReservationAddon::create([
                    'reservation_id' => $reservation->id, 'addon_id' => $line->addonId, 'quantity' => (int) $line->quantity,
                    'unit_price_cents' => $line->unitCents, 'total_cents' => $line->amountCents,
                ]);
            }
        }

        return $reservation->setRelation('customer', $customer);
    }

    /**
     * One driver record per person on this booking, each waiting for staff approval, with the
     * license photos from checkout moved onto it. Photos are kept for Policy 4 after the return.
     */
    private function attachDrivers(Reservation $reservation, ReservationHold $hold, Customer $customer, Quote $quote): void
    {
        $details = $hold->details ?? [];
        $extra = array_values(array_filter((array) ($details['drivers'] ?? []), 'is_array'));
        $feeLine = $quote->line(LineKind::AdditionalDriver);
        $fee = $feeLine && $extra !== [] ? intdiv((int) $feeLine->amountCents, count($extra)) : 0;
        $days = $this->policy->value('drivers.license_image_retention_days');
        $purgeAfter = is_numeric($days) ? $reservation->return_at->addDays((int) $days) : null;

        $people = [['renter', (array) $details['renter'], 'primary', $customer->id, 0]];
        foreach ($extra as $d) {
            $people[] = [(string) ($d['key'] ?? ''), $d, 'additional', null, $fee];
        }

        foreach ($people as [$slot, $person, $role, $customerId, $feeCents]) {
            $name = preg_split('/\s+/', trim((string) ($person['full_name'] ?? ''))) ?: [];
            $last = count($name) > 1 ? (string) array_pop($name) : '';
            $driver = Driver::create([
                'customer_id' => $customerId,
                'first_name' => mb_substr(implode(' ', $name), 0, 80),
                'last_name' => mb_substr($last, 0, 80),
                'email' => ($person['email'] ?? '') !== '' ? mb_strtolower(trim((string) $person['email'])) : null,
                'date_of_birth' => (string) ($person['dob'] ?? ''),
                'license_state' => mb_substr(trim((string) ($person['license_region'] ?? '')), 0, 80) ?: null,
                'license_expires_on' => ($person['license_expires'] ?? '') !== '' ? $person['license_expires'] : null,
                'approval_status' => DriverApprovalStatus::Pending,
            ]);
            $reservation->drivers()->attach($driver->id, ['role' => $role, 'fee_cents' => $feeCents]);

            if ($slot !== '') {
                LicenseImage::where('reservation_hold_id', $hold->id)->where('slot', $slot)->whereNull('purged_at')
                    ->update(['driver_id' => $driver->id, 'purge_after' => $purgeAfter]);
            }
        }
    }

    /** @return array<string, array{value: mixed, status: string}> the rules this booking was made under */
    private function policySnapshot(): array
    {
        $keys = ['drivers.min_age', 'money.deposit_timing', 'trip.miles_per_day',
            'trip.fuel_policy', 'booking.free_cancellation_hours', 'booking.late_cancellation_refund_percent'];
        $snapshot = [];
        foreach ($keys as $key) {
            try {
                $snapshot[$key] = ['value' => $this->policy->value($key), 'status' => $this->policy->status($key)->value];
            } catch (\InvalidArgumentException) {
                // A key this catalog does not have; nothing to freeze.
            }
        }

        return $snapshot;
    }
}
