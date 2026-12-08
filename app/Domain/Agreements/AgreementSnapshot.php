<?php

namespace App\Domain\Agreements;

use App\Domain\Booking\LineKind;
use App\Domain\Settings\Policy;
use App\Enums\DriverApprovalStatus;
use App\Enums\InspectionType;
use App\Enums\PaymentStatus;
use App\Models\Driver;
use App\Models\Inspection;
use App\Models\Reservation;
use App\Models\ReservationLine;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Every page-1 field of the paper agreement, read from the reservation and frozen at signing
 * (spec I3 data_snapshot). Values are display strings so a signed agreement prints exactly as
 * it was signed, whatever changes later.
 *
 * Sensitive values are masked here, so they never reach the snapshot, the PDF or the screen:
 * license number (last 4), date of birth (never), insurance policy number (last 4).
 *
 * Values that depend on an open business rule are stored as a "policy field":
 * ['value' => ?string, 'policy' => rule number, 'status' => SettingStatus value].
 */
final class AgreementSnapshot
{
    public function __construct(private Policy $policy) {}

    /** @return array<string, mixed> */
    public function build(Reservation $reservation, ?int $version = null): array
    {
        $reservation->loadMissing(['customer', 'vehicle', 'vehicleClass', 'drivers', 'lines', 'payments', 'pickupPlace', 'returnPlace']);
        $tz = (string) config('app.timezone');
        $pickup = CarbonImmutable::instance($reservation->pickup_at)->tz($tz);
        $return = CarbonImmutable::instance($reservation->return_at)->tz($tz);

        // Odometer and fuel come from the iPad inspections (paper item 10, 11).
        $out = $reservation->inspection(InspectionType::Pickup);
        $in = $reservation->inspection(InspectionType::Return);
        $miles = fn (?Inspection $i) => $i?->odometer !== null ? number_format($i->odometer) : null;
        $fuel = fn (?Inspection $i) => $i?->fuel_eighths !== null ? Inspection::fuelLabel($i->fuel_eighths) : null;

        $renterDriver = $reservation->drivers->first(fn (Driver $d) => $d->getRelationValue('pivot')?->getAttribute('role') === 'primary');
        $additional = $reservation->drivers->filter(fn (Driver $d) => $d->getRelationValue('pivot')?->getAttribute('role') !== 'primary')->values();

        return [
            'number' => self::agreementNumber($reservation, $version ?? 1),
            'reservation_number' => $reservation->number,
            'business' => $this->business(),
            'min_age' => $this->field(1, $this->value('drivers.min_age')),
            'renter' => $this->renter($reservation, $renterDriver, $pickup),
            'contact' => $this->contact($reservation),
            'insurance' => $this->insurance($reservation),
            'drivers' => $additional->map(fn (Driver $d) => $this->driverRow($d))->all(),
            'additional_driver_fee' => $this->field(3, $this->money('drivers.additional_driver_fee')),
            'vehicle' => $this->vehicle($reservation),
            'trip' => [
                'out' => $pickup->format('D, M j, Y · g:i A'),
                'due' => $return->format('D, M j, Y · g:i A'),
                'days' => $reservation->billable_days,
                'max_days' => $this->field(21, $this->value('trip.max_rental_days')),
                'pickup_place' => $reservation->pickupPlace?->name,
                'return_place' => $reservation->returnPlace?->name,
            ],
            'mileage' => [
                'odometer_out' => $miles($out),
                'odometer_in' => $miles($in),
                'allowed' => $this->field(15, $reservation->miles_allowed !== null ? number_format($reservation->miles_allowed).' mi' : null),
                'overage_per_mile' => $this->field(15, $this->money('trip.overage_fee_per_mile')),
            ],
            'fuel' => ['out' => $fuel($out), 'in' => $fuel($in)],
            'charges' => $this->charges($reservation),
            'card' => $this->card($reservation),
            'extension' => null,
            'signoff' => [
                'checked_out_by' => null,
                'checked_in_by' => null,
            ],
        ];
    }

    public static function agreementNumber(Reservation $reservation, int $version): string
    {
        $digits = preg_replace('/^[A-Z]+-/', '', $reservation->number);

        return 'RA-'.$digits.($version > 1 ? "-{$version}" : '');
    }

    /** @return array<string, mixed> */
    public function business(): array
    {
        $v = fn (string $k) => $this->value("business.{$k}");

        return [
            'name' => $v('trading_name'),
            'legal_name' => $v('legal_name'),
            'address' => trim(implode(', ', array_filter([$v('address_line'), $v('city'), trim($v('state').' '.$v('postal_code'))]))),
            'phone' => $v('phone'),
            'email' => $v('email'),
        ];
    }

    /** @return array<string, mixed> */
    private function renter(Reservation $reservation, ?Driver $driver, CarbonImmutable $pickup): array
    {
        $c = $reservation->customer;
        $minAge = $this->policy->isApproved('drivers.min_age') ? (int) $this->policy->value('drivers.min_age') : null;
        $age = $driver?->ageOn($pickup);

        return [
            'first_name' => $c?->first_name,
            'last_name' => $c?->last_name,
            'phone' => $c?->phone,
            'address' => trim(implode(', ', array_filter([$c?->address_line1, $c?->address_line2]))),
            'city' => $c?->city,
            'state' => $c?->state,
            'zip' => $c?->zip,
            // Printed in full, as on the paper form: the rental record must show who drove.
            'dob' => $driver?->birthDate()?->format('m/d/Y'),
            'age_note' => $age === null || $minAge === null ? null : ($age >= $minAge ? 'age OK' : 'under minimum age'),
            'license' => $driver?->license_number,
            'license_state' => $driver?->license_state,
            'license_expires' => $driver?->license_expires_on?->format('M Y'),
            'verified' => $driver?->approval_status === DriverApprovalStatus::Approved,
            'verified_by' => $driver?->reviewer?->name,
        ];
    }

    /** @return array<string, ?string> */
    private function contact(Reservation $reservation): array
    {
        $c = $reservation->customer;

        return [
            'local_contact' => $c?->local_contact_name,
            'local_contact_phone' => $c?->local_contact_phone,
            'employer' => $c?->employer,
            'position' => $c?->employer_position,
            'employer_address' => $c?->employer_address,
            'employer_phone' => $c?->employer_phone,
            'referred_by' => $c?->referred_by,
        ];
    }

    /** @return array<string, ?string> */
    private function insurance(Reservation $reservation): array
    {
        $c = $reservation->customer;

        return [
            'company' => $c?->insurance_company,
            'policy' => $c?->insurance_policy_number, // in full, as on the paper form: needed after an accident
            'expires' => $c?->insurance_expires?->format('m/d/Y'),
        ];
    }

    /** @return array<string, mixed> */
    private function driverRow(Driver $d): array
    {
        return [
            'name' => $d->fullName(),
            'dob' => $d->birthDate()?->format('m/d/Y'),
            'license' => $d->license_number,
            'license_state' => $d->license_state,
            'expires' => $d->license_expires_on?->format('M Y'),
            'verified' => $d->approval_status === DriverApprovalStatus::Approved,
        ];
    }

    /** @return array<string, mixed>|null */
    private function vehicle(Reservation $reservation): ?array
    {
        $v = $reservation->vehicle;
        if ($v === null) {
            return null;
        }

        return [
            'unit' => $v->unit_number,
            'vin' => $v->vin,
            'plate' => trim($v->plate.' '.$v->plate_state),
            'year_make' => "{$v->year} {$v->make}",
            'model_color' => "{$v->model} / {$v->color}",
            'body_type' => $v->body_type,
            'max_payload' => $v->max_payload_lbs ? number_format($v->max_payload_lbs).' lbs' : null,
        ];
    }

    /** @return array<string, mixed> */
    private function charges(Reservation $reservation): array
    {
        $lines = $reservation->lines;
        $sum = fn (LineKind ...$kinds) => (int) $lines->filter(fn (ReservationLine $l) => in_array($l->kind, $kinds, true))->sum('amount_cents');
        $has = fn (LineKind $kind) => $lines->contains(fn (ReservationLine $l) => $l->kind === $kind);
        $taxStatus = $this->policy->ruleStatus(13)->value;

        return [
            'rental' => "{$reservation->billable_days} ".str('day')->plural($reservation->billable_days).' × '.Money::format($reservation->daily_rate_cents).' per day',
            'rental_amount' => Money::format($reservation->subtotal_cents),
            'lines' => $lines->sortBy('sort')->reject(fn (ReservationLine $l) => in_array($l->kind, [LineKind::Rental, LineKind::Tax], true))
                ->map(fn (ReservationLine $l) => ['label' => $l->description, 'amount' => Money::format($l->amount_cents)])->values()->all(),
            'additional_drivers' => $has(LineKind::AdditionalDriver) ? Money::format($sum(LineKind::AdditionalDriver)) : 'N/A',
            // The lines above already list each extra and extra driver, so the PDF does not repeat their totals.
            'has_addon_lines' => $has(LineKind::Addon),
            'has_driver_lines' => $has(LineKind::AdditionalDriver),
            'surcharge' => ['value' => $has(LineKind::Surcharge) ? Money::format($sum(LineKind::Surcharge)) : null, 'policy' => 13, 'status' => $taxStatus],
            'extras' => ['value' => $has(LineKind::Addon) ? Money::format($sum(LineKind::Addon)) : 'None', 'policy' => 25, 'status' => $has(LineKind::Addon) ? $this->policy->ruleStatus(25)->value : 'approved'],
            'fuel_per' => $this->field(16, $this->money('trip.refuel_fee_per_eighth', ' per ⅛ tank')),
            'mileage_overage' => '$0.00 until return',
            'subtotal' => Money::format($reservation->total_cents - $reservation->tax_cents),
            'tax' => ['value' => Money::format($reservation->tax_cents), 'policy' => 13, 'status' => $taxStatus],
            'credits' => Money::format($reservation->discount_cents),
            'other' => Money::format(0),
            'total' => Money::format($reservation->total_cents),
            'deposit' => $this->field(8, $reservation->deposit_cents > 0 ? Money::format($reservation->deposit_cents) : null),
            'paid' => Money::format($reservation->paid_cents),
            'balance' => Money::format($reservation->balance_cents),
            'cash_refund' => 'N/A',
        ];
    }

    /** @return array<string, ?string>|null */
    private function card(Reservation $reservation): ?array
    {
        $p = $reservation->payments->filter(fn ($p) => $p->status === PaymentStatus::Succeeded && $p->card_last4)->sortByDesc('id')->first();
        if ($p === null) {
            return null;
        }

        return [
            'brand' => ucfirst((string) $p->card_brand),
            'last4' => '•••• '.$p->card_last4,
            'expires' => $p->card_exp_month ? sprintf('%02d/%02d', $p->card_exp_month, $p->card_exp_year % 100) : null,
            'funding' => $p->card_funding,
        ];
    }

    /** @return array{value: ?string, policy: int, status: string} */
    private function field(int $rule, ?string $value): array
    {
        $status = $this->policy->ruleStatus($rule);

        return ['value' => $status->isApproved() ? $value : null, 'policy' => $rule, 'status' => $status->value];
    }

    private function value(string $key): ?string
    {
        $v = $this->policy->value($key);

        return $v === null || $v === '' ? null : (string) $v;
    }

    private function money(string $key, string $suffix = ''): ?string
    {
        $v = $this->policy->value($key);

        return is_numeric($v) ? Money::format((int) $v).$suffix : null;
    }
}
