<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Booking\HoldExpired;
use App\Domain\Booking\HoldQuote;
use App\Domain\Booking\LineKind;
use App\Domain\Booking\Quote;
use App\Domain\Booking\QuoteLine;
use App\Domain\Payments\Gateway\IntentRequest;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\PaymentPlans;
use App\Domain\Payments\PaymentSession;
use App\Domain\Settings\Policy;
use App\Enums\DriverApprovalStatus;
use App\Enums\PaymentPlan;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\ReservationSource;
use App\Enums\ReservationStatus;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\LicenseImage;
use App\Models\NumberSequence;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\ReservationAddon;
use App\Models\ReservationHold;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Step 5 "Pay": the hold becomes a booking waiting for payment (so the car stays
 * ours), then a PaymentIntent is opened for the amount due now (spec I6 money flow 1).
 * Safe to call again: a retry or a change of plan reuses the same booking and intent.
 */
final class StartBookingPayment
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly PaymentPlans $plans,
        private readonly HoldQuote $quotes,
        private readonly Policy $policy,
    ) {}

    public function run(ReservationHold $hold, PaymentPlan $plan, bool $smsOptIn = false): PaymentSession
    {
        if (! $this->plans->isOffered($plan)) {
            throw new LogicException('That payment option is not offered.');
        }

        $reservation = $this->reservationFor($hold, $plan, $smsOptIn);
        $customer = $reservation->customer;
        if ($customer === null) {
            throw new LogicException('The booking has no customer.');
        }

        if ($customer->stripe_customer_id === null) {
            $customer->update(['stripe_customer_id' => $this->gateway->customer(
                null, $customer->email, $customer->fullName(), $customer->phone, "cust:{$customer->id}",
            )]);
        }

        $due = $this->plans->dueNowCents($plan, $reservation->total_cents);

        return $this->intentFor($reservation, $customer, $due);
    }

    private function reservationFor(ReservationHold $hold, PaymentPlan $plan, bool $smsOptIn): Reservation
    {
        $minutes = (int) $this->policy->value('system.checkout_hold_minutes');

        return DB::transaction(function () use ($hold, $plan, $smsOptIn, $minutes) {
            $hold = ReservationHold::whereKey($hold->id)->lockForUpdate()->firstOrFail();

            if ($hold->reservation_id !== null) {
                $reservation = Reservation::whereKey($hold->reservation_id)->lockForUpdate()->firstOrFail();
                if ($reservation->status !== ReservationStatus::PendingPayment) {
                    throw new HoldExpired('This booking can no longer be paid here.');
                }
                $reservation->update(['payment_plan' => $plan, 'payment_expires_at' => now()->addMinutes(max(1, $minutes)), 'sms_opt_in' => $smsOptIn]);

                return $reservation;
            }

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
            $reservation = $this->createReservation($hold, $quote, $customer, $plan, $smsOptIn, $minutes);
            $this->attachDrivers($reservation, $hold, $customer, $quote);
            $hold->update(['reservation_id' => $reservation->id]);

            return $reservation;
        });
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

        return Customer::firstOrCreate(['email' => $email], [
            'first_name' => mb_substr(implode(' ', $name), 0, 80),
            'last_name' => mb_substr($last, 0, 80),
            'phone' => $renter['phone'] ?? null,
            'address_line1' => $renter['address_line1'] ?? null,
            'city' => $renter['city'] ?? null,
            'state' => $renter['region'] ?? null,
            'zip' => $renter['zip'] ?? null,
        ]);
    }

    private function createReservation(ReservationHold $hold, Quote $quote, Customer $customer, PaymentPlan $plan, bool $smsOptIn, int $minutes): Reservation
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
            'source' => ReservationSource::Web,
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
            'payment_expires_at' => now()->addMinutes(max(1, $minutes)),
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
        $keys = ['drivers.min_age', 'money.deposit_timing', 'money.booking_payment_plans', 'money.booking_part_percent', 'trip.miles_per_day',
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

    private function intentFor(Reservation $reservation, Customer $customer, int $due): PaymentSession
    {
        $open = $reservation->payments()->where('purpose', PaymentPurpose::Booking)
            ->whereNotIn('status', [PaymentStatus::Succeeded, PaymentStatus::Canceled])->latest('id')->first();

        if ($open?->stripe_payment_intent_id !== null) {
            $intent = $this->gateway->retrieveIntent($open->stripe_payment_intent_id);
            if ($intent->status->isInFlight()) {
                throw new LogicException('This payment is already being processed.');
            }
            if ($intent->amountCents !== $due) {
                $intent = $this->gateway->updateAmount($intent->id, $due);
                $open->update(['amount_cents' => $due]);
            }

            return new PaymentSession($open, (string) $intent->clientSecret);
        }

        $attempt = $reservation->payments()->where('purpose', PaymentPurpose::Booking)->count() + 1;
        $payment = $open ?? Payment::create([
            'reservation_id' => $reservation->id,
            'customer_id' => $customer->id,
            'purpose' => PaymentPurpose::Booking,
            'amount_cents' => $due,
            'idempotency_key' => "res:{$reservation->id}:booking:{$attempt}",
        ]);

        $intent = $this->gateway->createIntent(new IntentRequest(
            amountCents: $due,
            customerId: (string) $customer->stripe_customer_id,
            idempotencyKey: $payment->idempotency_key,
            description: "Coastal Ride booking {$reservation->number}",
            metadata: ['reservation' => $reservation->number, 'purpose' => PaymentPurpose::Booking->value, 'environment' => (string) app()->environment()],
            receiptEmail: null,
        ));
        $payment->update(['stripe_payment_intent_id' => $intent->id, 'status' => $intent->status, 'amount_cents' => $intent->amountCents]);

        return new PaymentSession($payment, (string) $intent->clientSecret);
    }
}
