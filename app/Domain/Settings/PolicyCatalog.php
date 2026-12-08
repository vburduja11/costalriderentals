<?php

namespace App\Domain\Settings;

use App\Domain\Settings\RuleGroup as G;
use App\Domain\Settings\SettingStatus as S;
use App\Domain\Settings\SettingType as T;
use InvalidArgumentException;

/**
 * The 27 open business rules (admin page 9 numbering, which the technical spec
 * uses: Policy 4 = license retention, Policy 8 = deposit, Policy 23 = cancellation)
 * plus business details and system switches.
 *
 * No values are invented (spec rule A): every rule starts empty except rule 5
 * (decided: staff check IDs by hand) and rule 27 (SMS off at launch).
 * Paper-form figures are shown as hints only.
 */
final class PolicyCatalog
{
    /** @var array<int, RuleDefinition>|null */
    private static ?array $rules = null;

    /** @return array<int, RuleDefinition> keyed 1..27 */
    public static function rules(): array
    {
        return self::$rules ??= self::build();
    }

    public static function rule(int $number): RuleDefinition
    {
        return self::rules()[$number] ?? throw new InvalidArgumentException("There is no business rule {$number}.");
    }

    /** @return list<SettingDefinition> */
    public static function businessSettings(): array
    {
        $b = fn (string $key, string $label, mixed $value, T $type = T::Text) => new SettingDefinition(
            key: "business.{$key}", group: G::Business, label: $label, type: $type,
            initialValue: $value, initialStatus: $value === null ? S::NotConfigured : S::Approved,
        );

        // From spec page A ("Business on documents").
        return [
            $b('trading_name', 'Name customers see', 'Coastal Ride Rentals'),
            $b('legal_name', 'Legal business name', 'Destiny Car Sales, Inc.'),
            $b('address_line', 'Street address', '43 Beal Pkwy SE'),
            $b('city', 'City', 'Fort Walton Beach'),
            $b('state', 'State', 'FL'),
            $b('postal_code', 'ZIP code', '32548'),
            $b('phone', 'Phone', '(850) 428-4206'),
            $b('email', 'Customer email address', null),
            $b('seller_tax_id', 'Florida sales tax (seller) ID', null),
        ];
    }

    /** @return list<SettingDefinition> */
    public static function systemSettings(): array
    {
        return [
            // Role matrix (spec I4): counter staff + deposits/refunds needs client approval.
            new SettingDefinition(
                key: 'system.counter_staff_can_refund', group: G::System, type: T::Boolean,
                label: 'Counter staff can capture deposits and send refunds',
            ),
            // Spec I2 / Figma 01b: a car is kept for "about 15 minutes" during checkout.
            new SettingDefinition(
                key: 'system.checkout_hold_minutes', group: G::System, type: T::Duration, unit: 'minutes', max: 120,
                label: 'How long a car is kept while a customer checks out', initialValue: 15,
            ),
            // Spec I8 retention table: license photos uploaded at checkout that never became a booking.
            new SettingDefinition(
                key: 'system.abandoned_license_upload_days', group: G::System, type: T::Duration, unit: 'days', max: 90,
                label: 'Delete license photos from unfinished checkouts after', initialValue: 7,
            ),
            // Spec I7: pickup reminder email "day before (time is a setting)".
            new SettingDefinition(
                key: 'system.pickup_reminder_hours', group: G::System, type: T::Duration, unit: 'hours', max: 168,
                label: 'Send the pickup reminder email this long before pickup', initialValue: 24,
            ),
        ];
    }

    /** @return list<SettingDefinition> */
    public static function allSettings(): array
    {
        $rules = array_merge(...array_values(array_map(fn (RuleDefinition $r) => $r->settings, self::rules())));

        return [...$rules, ...self::businessSettings(), ...self::systemSettings()];
    }

    public static function setting(string $key): SettingDefinition
    {
        foreach (self::allSettings() as $setting) {
            if ($setting->key === $key) {
                return $setting;
            }
        }

        throw new InvalidArgumentException("Unknown setting [{$key}].");
    }

    /** @return array<int, RuleDefinition> */
    private static function build(): array
    {
        $rules = [];

        $add = function (
            int $n, G $group, string $title, string $hint, string $question, string $showsOn,
            array $settings, ?string $paper = null, S $status = S::NeedsClientApproval, ?string $managedOn = null,
        ) use (&$rules): void {
            $rules[$n] = new RuleDefinition(
                number: $n, group: $group, title: $title, hint: $hint, question: $question, showsOn: $showsOn,
                settings: array_values(array_map(fn (array $s) => new SettingDefinition(...[
                    'group' => $group, 'policyNumber' => $n, 'initialStatus' => $status, ...$s,
                ]), $settings)),
                paperHint: $paper, initialStatus: $status, managedOn: $managedOn,
            );
        };

        $dayOrTrip = ['day' => 'Per day', 'trip' => 'Per trip'];

        // ── Drivers & ID ────────────────────────────────────────────────
        $add(1, G::Drivers, 'Minimum driver age', 'Youngest renter allowed',
            'How old must a driver be?', 'the booking site, the agreement header and driver approval',
            [['key' => 'drivers.min_age', 'label' => 'Minimum age', 'type' => T::Integer, 'unit' => 'years', 'max' => 99,
                'suggestions' => [21 => 'Same as paper form', 23 => null, 25 => 'Common for big rental chains']]],
            paper: 'Your paper agreement says 21. Pick it to keep the same rule.');

        $add(2, G::Drivers, 'Under-25 surcharge', 'Extra charge for young drivers',
            'Do drivers under 25 pay extra?', 'the price on the booking site and the agreement',
            [
                ['key' => 'drivers.under_25_surcharge_enabled', 'label' => 'Charge drivers under 25 extra', 'type' => T::Boolean],
                ['key' => 'drivers.under_25_surcharge', 'label' => 'Extra charge', 'type' => T::Money, 'requiredWhen' => ['drivers.under_25_surcharge_enabled' => true]],
                ['key' => 'drivers.under_25_surcharge_per', 'label' => 'Charged', 'type' => T::Choice, 'options' => $dayOrTrip, 'requiredWhen' => ['drivers.under_25_surcharge_enabled' => true]],
            ],
            paper: 'Not offered for now in the design.');

        $add(3, G::Drivers, 'Additional driver fee and limit', 'Price and how many drivers',
            'What does an extra driver cost, and how many are allowed?', 'the booking site extras step and the agreement',
            [
                ['key' => 'drivers.additional_driver_fee', 'label' => 'Fee for each extra driver', 'type' => T::Money],
                ['key' => 'drivers.additional_driver_fee_per', 'label' => 'Charged', 'type' => T::Choice, 'options' => $dayOrTrip],
                ['key' => 'drivers.max_additional_drivers', 'label' => 'Most extra drivers allowed', 'type' => T::Integer, 'max' => 20],
            ]);

        $add(4, G::Drivers, 'License image retention', 'How long we keep ID photos',
            'How long do we keep driver\'s license photos after a trip closes?', 'the privacy policy and the nightly clean-up',
            [['key' => 'drivers.license_image_retention_days', 'label' => 'Keep for', 'type' => T::Duration, 'unit' => 'days', 'max' => 3650]],
            paper: 'Example from the spec: 30 days after the trip closes.');

        $add(5, G::Drivers, 'How IDs are checked', 'Staff check by hand. No paid ID service.',
            'How are driver\'s licenses checked?', 'driver approval and the pickup check-out',
            [['key' => 'drivers.id_check_method', 'label' => 'Checked by', 'type' => T::Choice,
                'options' => ['staff_by_hand' => 'Our staff check by hand'], 'initialValue' => 'staff_by_hand',
                'summaries' => ['staff_by_hand' => 'our staff']]],
            paper: 'Decided: our staff check photo, name, expiry and age, then compare with the real card at pickup.',
            status: S::Approved);

        $add(6, G::Drivers, 'Driver approval timing', 'How early drivers must be approved',
            'How long before pickup must a driver be approved?', 'the booking confirmation and driver approval',
            [
                ['key' => 'drivers.approval_deadline_hours', 'label' => 'Approved at least', 'type' => T::Duration, 'unit' => 'hours', 'max' => 720],
                ['key' => 'drivers.unapproved_at_pickup', 'label' => 'If a driver is not approved by pickup', 'type' => T::Text],
            ]);

        $add(7, G::Drivers, 'Refund if a driver is rejected', 'Full, partial or none',
            'If we reject a driver, how much do they get back?', 'driver approval and the cancellation email',
            [
                ['key' => 'drivers.rejected_driver_refund', 'label' => 'Refund', 'type' => T::Choice,
                    'options' => ['full' => 'Full refund', 'partial' => 'Partial refund', 'none' => 'No refund']],
                ['key' => 'drivers.rejected_driver_refund_percent', 'label' => 'Partial refund (percent of what they paid)', 'type' => T::Percent, 'requiredWhen' => ['drivers.rejected_driver_refund' => 'partial']],
            ],
            status: S::PolicyPending);

        // ── Money & deposits ────────────────────────────────────────────
        $add(8, G::Money, 'Deposit amount per vehicle type', 'Hold amount for each type',
            'How much is the security deposit for each vehicle type?', 'the booking site, the agreement and the deposit hold',
            [['key' => 'money.deposit_amounts', 'label' => 'Deposit per vehicle type', 'type' => T::ManagedElsewhere, 'managedBy' => Managed\DepositAmounts::class]],
            managedOn: 'Fleet › Vehicle types');

        $add(9, G::Money, 'When to place the deposit hold', 'At booking or at pickup',
            'When should the deposit hold go on the card?', 'the booking site, the payment step and the counter',
            [['key' => 'money.deposit_timing', 'label' => 'Place the hold', 'type' => T::Choice,
                'options' => ['at_booking' => 'At booking', 'at_pickup' => 'At pickup']]],
            paper: 'The design places it at pickup (card holds expire after about 7 days).');

        $add(10, G::Money, 'Rentals longer than the hold window', 'What to do past 7 days',
            'What happens to the deposit when a rental is longer than a card hold lasts?', 'deposits on long rentals',
            [['key' => 'money.long_rental_deposit', 'label' => 'For long rentals', 'type' => T::Choice,
                'options' => ['renew_hold' => 'Place the hold again', 'charge_and_refund' => 'Charge it, then refund', 'no_deposit' => 'No deposit']]]);

        $add(11, G::Money, 'Deposit release timing', 'How soon after return',
            'How soon after a clean return is the deposit released?', 'the return check-in and the deposit release email',
            [['key' => 'money.deposit_release_hours', 'label' => 'Release after', 'type' => T::Duration, 'unit' => 'hours', 'max' => 720]],
            paper: 'Placeholder in the design: 48 hours after a clear inspection.');

        $add(12, G::Money, 'Payment options', 'Cards, debit, cash',
            'How can customers pay?', 'the payment step and the counter',
            [
                ['key' => 'money.payment_options', 'label' => 'Accept', 'type' => T::MultiChoice,
                    'options' => ['card' => 'Credit cards', 'debit' => 'Debit cards', 'apple_pay' => 'Apple Pay', 'google_pay' => 'Google Pay', 'cash' => 'Cash at the counter']],
                ['key' => 'money.booking_payment_plans', 'label' => 'When booking online, customers may', 'type' => T::MultiChoice,
                    'options' => ['full' => 'Pay the full rental total', 'part' => 'Pay part now, the rest before pickup']],
                ['key' => 'money.booking_part_percent', 'label' => 'Part paid when booking (percent of the total)', 'type' => T::Percent,
                    'requiredWhen' => ['money.booking_payment_plans' => 'part']],
            ]);

        $add(13, G::Money, 'Taxes and surcharges', 'Florida tax and fees',
            'Which taxes and surcharges apply?', 'every price, invoice and receipt',
            [['key' => 'money.taxes_and_fees', 'label' => 'Taxes and fees', 'type' => T::ManagedElsewhere, 'managedBy' => Managed\TaxesAndFees::class]],
            paper: 'Paper: $2.00/day government surcharge; sales tax example about 7%. Confirm with the accountant.',
            managedOn: 'Settings › Taxes and fees');

        $add(14, G::Money, 'Insurance and protection', 'What renters must have',
            'What insurance must renters have?', 'the booking site and the agreement',
            [['key' => 'money.insurance_requirement', 'label' => 'Wording shown to renters', 'type' => T::Text]],
            paper: 'Renter\'s own insurance is primary under Florida law.',
            status: S::PolicyPending);

        // ── Trip rules ──────────────────────────────────────────────────
        $add(15, G::Trip, 'Mileage allowance and overage fee', 'Miles per day and price per extra mile',
            'How many miles are included, and what does each extra mile cost?', 'the booking site, the agreement and the return check-in',
            [
                ['key' => 'trip.miles_per_day', 'label' => 'Miles included per day', 'type' => T::Integer, 'unit' => 'miles', 'max' => 10000],
                ['key' => 'trip.overage_fee_per_mile', 'label' => 'Price per extra mile', 'type' => T::Money],
            ],
            paper: 'Paper example: 3,000 miles.');

        $add(16, G::Trip, 'Fuel and refuel charge', 'Return full or pay a refuel fee',
            'How does fuel work?', 'the agreement and the return check-in',
            [
                ['key' => 'trip.fuel_rule', 'label' => 'Fuel rule', 'type' => T::Choice,
                    'options' => ['return_same_level' => 'Return at the same level', 'return_full' => 'Return full']],
                ['key' => 'trip.refuel_fee_per_eighth', 'label' => 'Refuel charge for each 1/8 tank missing', 'type' => T::Money],
            ],
            paper: 'Paper: rates do not include fuel.');

        $add(17, G::Trip, 'Late return grace period and fees', 'Minutes allowed, then the charge',
            'How late can a car come back before a fee, and what is the fee?', 'the agreement and the return check-in',
            [
                ['key' => 'trip.late_grace_minutes', 'label' => 'Grace period', 'type' => T::Duration, 'unit' => 'minutes', 'max' => 1440],
                ['key' => 'trip.late_fee', 'label' => 'Late fee', 'type' => T::Money],
                ['key' => 'trip.late_fee_per', 'label' => 'Charged', 'type' => T::Choice, 'options' => ['hour' => 'Per hour', 'day' => 'Per day']],
            ]);

        $add(18, G::Trip, 'Damage and cleaning fees', 'Wording shown to renters',
            'What do we tell renters about damage and cleaning fees?', 'the agreement and the return charges',
            [
                ['key' => 'trip.damage_cleaning_wording', 'label' => 'Wording', 'type' => T::Text],
                ['key' => 'trip.cleaning_fee', 'label' => 'Cleaning fee (leave blank if none)', 'type' => T::Money, 'optional' => true],
            ],
            status: S::PolicyPending);

        $add(19, G::Trip, 'Prohibited uses', 'Off-road, smoking, pets',
            'What may renters not do with the car?', 'the agreement',
            [['key' => 'trip.prohibited_uses', 'label' => 'Not allowed (one per line)', 'type' => T::Text]],
            paper: 'The paper form lists 13 (for example smoking, pets, off-road, leaving Florida).',
            status: S::PolicyPending);

        $add(20, G::Trip, 'Pickup and return hours', 'Open hours and after-hours returns',
            'When can customers pick up and return cars?', 'the booking site search and the agreement',
            [
                ['key' => 'trip.pickup_return_hours', 'label' => 'Hours', 'type' => T::ManagedElsewhere, 'managedBy' => Managed\OpeningHours::class],
                ['key' => 'trip.after_hours_returns', 'label' => 'Allow after-hours returns', 'type' => T::Boolean],
            ],
            managedOn: 'Settings › Business hours');

        $add(21, G::Trip, 'Minimum and maximum rental length', 'Paper form says 1 to 30 days',
            'What are the shortest and longest rentals?', 'the booking site search',
            [
                ['key' => 'trip.min_rental_days', 'label' => 'Shortest rental', 'type' => T::Integer, 'unit' => 'days', 'max' => 365],
                ['key' => 'trip.max_rental_days', 'label' => 'Longest rental', 'type' => T::Integer, 'unit' => 'days', 'max' => 365],
            ],
            paper: 'Your paper form says 1 to 30 days.');

        $add(22, G::Trip, 'Turnaround buffer', 'Time between rentals to clean',
            'How much time do you need between rentals to clean a car?', 'availability on the booking site and the calendar',
            [['key' => 'trip.turnaround_buffer_minutes', 'label' => 'Time between rentals', 'type' => T::Duration, 'unit' => 'minutes', 'max' => 2880]]);

        // ── Booking & extras ────────────────────────────────────────────
        $add(23, G::Booking, 'Cancellation and refund terms', 'Deadlines and refund amounts',
            'What happens when a customer cancels?', 'the booking site, the confirmation email and Manage My Booking',
            [
                ['key' => 'booking.free_cancellation_hours', 'label' => 'Free cancellation up to this long before pickup', 'type' => T::Duration, 'unit' => 'hours', 'max' => 720],
                ['key' => 'booking.late_cancellation_refund_percent', 'label' => 'Refund after that (percent)', 'type' => T::Percent],
                ['key' => 'booking.cancellation_wording', 'label' => 'Wording shown to customers', 'type' => T::Text],
            ],
            status: S::PolicyPending);

        $add(24, G::Booking, 'When the agreement is signed', 'Online before pickup or at the counter',
            'When does the customer sign the rental agreement?', 'the booking flow, Manage My Booking and the counter',
            [['key' => 'booking.agreement_signing', 'label' => 'Sign', 'type' => T::Choice,
                'options' => ['online_before_pickup' => 'Online before pickup', 'at_counter' => 'At the counter', 'either' => 'Either']]]);

        $add(25, G::Booking, 'Add-on prices and pricing model', 'Per day or per trip',
            'What do the extras cost?', 'the booking site extras step and the agreement',
            [['key' => 'booking.addon_prices', 'label' => 'Add-on prices', 'type' => T::ManagedElsewhere, 'managedBy' => Managed\AddonPrices::class]],
            status: S::PriceToBeConfirmed, managedOn: 'Extras & Equipment');

        $add(26, G::Booking, 'Delivery area and fees', 'Where we deliver and the price',
            'Where do you deliver and collect cars, and what does it cost?', 'the booking site places step and delivery jobs',
            [
                ['key' => 'booking.delivery_zones', 'label' => 'Delivery zones and fees', 'type' => T::ManagedElsewhere, 'managedBy' => Managed\DeliveryPrices::class],
                // Figma "Delivery rules" (237:9449). Every one is a placeholder until the owner decides.
                ['key' => 'booking.delivery_notice_hours', 'label' => 'Booking notice needed', 'type' => T::Duration, 'unit' => 'hours', 'max' => 336],
                ['key' => 'booking.delivery_window_minutes', 'label' => 'Delivery time window', 'type' => T::Duration, 'unit' => 'minutes', 'max' => 480],
                ['key' => 'booking.delivery_hours', 'label' => 'Delivery hours', 'type' => T::Text],
                ['key' => 'booking.delivery_after_hours_fee', 'label' => 'After-hours surcharge', 'type' => T::Money],
                ['key' => 'booking.delivery_late_change_fee', 'label' => 'Collection fee if return place changes late', 'type' => T::Money],
                ['key' => 'booking.delivery_wait_minutes', 'label' => 'Staff waiting time included', 'type' => T::Duration, 'unit' => 'minutes', 'max' => 240],
            ],
            status: S::PriceToBeConfirmed, managedOn: 'Settings › Delivery & collection');

        // ── Messages ────────────────────────────────────────────────────
        $add(27, G::Messages, 'Text messages (SMS / 10DLC)', 'Registration for sending texts',
            'Should the app send text messages?', 'booking reminders (only if a paid SMS gateway is approved)',
            [['key' => 'messages.sms_enabled', 'label' => 'Send text messages', 'type' => T::Boolean, 'initialValue' => false]],
            paper: 'Texts need a paid gateway and carrier registration, so they are off at launch unless the owner approves an exception to the Stripe-only rule.',
            status: S::NotConfigured);

        ksort($rules);

        return $rules;
    }
}
