<?php

namespace App\Domain\Booking;

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Models\VehicleClass;
use App\Support\Money;

/**
 * The plain-language rental requirements shown on the review step and in the
 * FAQ. Every sentence is built from Business rules; nothing is invented. When a
 * value is missing the line says Coastal Ride will provide it, and anything not
 * approved carries a "Confirm" label (spec rule A).
 */
final class RentalRequirements
{
    public function __construct(private readonly Policy $policy) {}

    /**
     * @return list<array{key: string, icon: string, title: string, text: string, status: SettingStatus}>
     */
    public function all(?VehicleClass $class = null): array
    {
        return [
            $this->item('age', 'id-card', 'Minimum driver age', $this->ageText($class), $this->policy->ruleStatus(1)),
            $this->item('license', 'id-card', 'Valid driver’s license', 'Every driver needs a valid, unexpired license that is verified before pickup.', SettingStatus::Approved),
            $this->item('insurance', 'shield', 'Insurance', $this->text('money.insurance_requirement') ?? 'Proof-of-insurance requirements to be provided by Coastal Ride.', $this->policy->ruleStatus(14)),
            $this->item('deposit', 'card', 'Security deposit', $this->depositText($class), $this->depositStatus($class)),
            $this->item('mileage', 'gauge', 'Mileage', $this->mileageText(), $this->policy->ruleStatus(15)),
            $this->item('fuel', 'fuel', 'Fuel', $this->fuelText(), $this->policy->ruleStatus(16)),
            $this->item('late', 'clock', 'Late returns', $this->lateText(), $this->policy->ruleStatus(17)),
            $this->item('cancellation', 'calendar', 'Cancellation', $this->cancellationText(), $this->policy->ruleStatus(23)),
            $this->item('damage', 'alert', 'Damage responsibility', $this->text('trip.damage_cleaning_wording') ?? 'Damage and cleaning terms to be provided by Coastal Ride.', $this->policy->ruleStatus(18)),
            $this->item('prohibited', 'x', 'Prohibited uses', $this->prohibitedText(), $this->policy->ruleStatus(19)),
        ];
    }

    /** @return array{key: string, icon: string, title: string, text: string, status: SettingStatus}|null */
    public function find(string $key, ?VehicleClass $class = null): ?array
    {
        foreach ($this->all($class) as $item) {
            if ($item['key'] === $key) {
                return $item;
            }
        }

        return null;
    }

    public function minimumAge(?VehicleClass $class = null): ?int
    {
        $age = $class->min_driver_age ?? $this->policy->value('drivers.min_age');

        return is_numeric($age) ? (int) $age : null;
    }

    /** @return array{key: string, icon: string, title: string, text: string, status: SettingStatus} */
    private function item(string $key, string $icon, string $title, string $text, SettingStatus $status): array
    {
        return compact('key', 'icon', 'title', 'text', 'status');
    }

    private function text(string $key): ?string
    {
        $value = $this->policy->value($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function money(string $key): ?string
    {
        $value = $this->policy->value($key);

        return is_numeric($value) ? Money::format((int) $value) : null;
    }

    private function ageText(?VehicleClass $class): string
    {
        $age = $this->minimumAge($class);

        return $age === null
            ? 'Minimum age to be provided by Coastal Ride.'
            : "Drivers must be {$age} or older. Young-driver rules (if any) are shown in your price.";
    }

    private function depositText(?VehicleClass $class): string
    {
        $amount = $class?->deposit_cents;

        return $amount === null
            ? 'A refundable deposit is held per policy and released after return. Amount and method to be provided by Coastal Ride.'
            : 'A refundable deposit of '.Money::format($amount).' is held and released after return.';
    }

    private function depositStatus(?VehicleClass $class): SettingStatus
    {
        $timing = $this->policy->ruleStatus(9);
        if ($class?->deposit_cents === null) {
            return $timing->isApproved() ? SettingStatus::NeedsClientApproval : $timing;
        }

        return $this->policy->ruleStatus(8)->isApproved() ? $timing : $this->policy->ruleStatus(8);
    }

    private function mileageText(): string
    {
        $miles = $this->policy->value('trip.miles_per_day');
        $fee = $this->money('trip.overage_fee_per_mile');

        if (! is_numeric($miles)) {
            return 'Mileage allowance and any excess-mileage charge to be provided by Coastal Ride.';
        }

        return number_format((int) $miles).' miles included per day'.($fee ? ", then {$fee} per extra mile." : '.');
    }

    private function fuelText(): string
    {
        $rule = match ($this->policy->value('trip.fuel_rule')) {
            'return_full' => 'Return the car with a full tank',
            'return_same_level' => 'Return the car with the same fuel level',
            default => null,
        };
        if ($rule === null) {
            return 'Rates do not include fuel. Refuel terms to be provided by Coastal Ride.';
        }
        $fee = $this->money('trip.refuel_fee_per_eighth');

        return "Rates do not include fuel. {$rule}".($fee ? ", or a refuel charge of {$fee} per 1/8 tank applies." : '.');
    }

    private function lateText(): string
    {
        $grace = $this->policy->value('trip.late_grace_minutes');
        $fee = $this->money('trip.late_fee');
        $per = $this->policy->value('trip.late_fee_per') === 'day' ? 'day' : 'hour';

        if (! is_numeric($grace) && $fee === null) {
            return 'Grace period and late-return fees to be provided by Coastal Ride.';
        }

        return trim((is_numeric($grace) ? "{$grace}-minute grace period. " : '').($fee ? "After that, {$fee} per {$per}." : ''));
    }

    private function cancellationText(): string
    {
        if ($wording = $this->text('booking.cancellation_wording')) {
            return $wording;
        }
        $hours = $this->policy->value('booking.free_cancellation_hours');

        return is_numeric($hours)
            ? "Free cancellation up to {$hours} hours before pickup."
            : 'Cancellation and refund rules to be provided by Coastal Ride.';
    }

    private function prohibitedText(): string
    {
        $list = $this->text('trip.prohibited_uses');
        if ($list === null) {
            return 'List of prohibited uses to be provided by Coastal Ride.';
        }
        $items = array_values(array_filter(array_map('trim', preg_split('/\R/', $list) ?: [])));

        return 'Not allowed: '.implode(', ', array_map(fn (string $i) => lcfirst(rtrim($i, '.')), $items)).'.';
    }
}
