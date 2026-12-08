<?php

namespace App\Domain\Inspections;

use App\Domain\Booking\LineKind;
use App\Domain\Settings\Policy;
use App\Enums\InspectionType;
use App\Models\Inspection;

/**
 * Return compare (Figma 210:10952 / spec "Damage comparison"): miles driven vs allowed, fuel
 * difference, late return and new damage, priced from the business rules. A rule the owner has
 * not set gives no amount (never a made-up one) and shows "Needs client approval".
 */
final class ReturnCharges
{
    public function __construct(private Policy $policy) {}

    /**
     * @return array{
     *     pickup: Inspection|null,
     *     miles: array{out: int|null, in: int|null, driven: int|null, allowed: int|null, extra: int},
     *     fuel: array{out: int|null, in: int|null, missing: int},
     *     late_minutes: int,
     *     lines: list<array{kind: LineKind, label: string, detail: string, amount_cents: int|null, policy: int|null, status: string}>,
     *     total_cents: int
     * }
     */
    public function for(Inspection $return): array
    {
        $reservation = $return->reservation;
        $pickup = $reservation->inspection(InspectionType::Pickup);
        $days = max(1, (int) $reservation->billable_days);

        $out = $pickup?->odometer;
        $in = $return->odometer;
        $driven = ($out !== null && $in !== null) ? max(0, $in - $out) : null;
        $perDay = $this->int('trip.miles_per_day');
        $allowed = $perDay !== null ? $perDay * $days : null;
        $extraMiles = ($driven !== null && $allowed !== null) ? max(0, $driven - $allowed) : 0;

        $fuelOut = $pickup?->fuel_eighths;
        $fuelIn = $return->fuel_eighths;
        $target = $this->policy->value('trip.fuel_rule') === 'return_full' ? 8 : $fuelOut;
        $missing = ($target !== null && $fuelIn !== null) ? max(0, $target - $fuelIn) : 0;

        $back = $return->completed_at ?? now();
        $grace = $this->int('trip.late_grace_minutes') ?? 0;
        $lateMinutes = (int) max(0, $reservation->return_at->diffInMinutes($back, false) - $grace);

        $lines = [];
        if ($extraMiles > 0 || $allowed === null) {
            $fee = $this->int('trip.overage_fee_per_mile');
            $lines[] = $this->line(LineKind::Mileage, 'Extra miles', $allowed === null
                ? 'Miles allowed not set yet'
                : number_format($extraMiles).' miles over '.number_format($allowed), $fee !== null && $allowed !== null ? $fee * $extraMiles : null, 15);
        }
        if ($missing > 0) {
            $fee = $this->int('trip.refuel_fee_per_eighth');
            $lines[] = $this->line(LineKind::Fuel, 'Refuel', "{$missing}/8 tank missing", $fee !== null ? $fee * $missing : null, 16);
        }
        if ($lateMinutes > 0) {
            $fee = $this->int('trip.late_fee');
            $per = $this->policy->value('trip.late_fee_per') === 'day' ? 1440 : 60;
            $units = (int) ceil($lateMinutes / $per);
            $lines[] = $this->line(LineKind::LateReturn, 'Late return', $this->duration($lateMinutes).' late', $fee !== null ? $fee * $units : null, 17);
        }
        foreach ($return->newDamages() as $i => $damage) {
            $lines[] = $this->line(LineKind::Damage, 'Damage '.($i + 1), $damage->summary(), $damage->charge_cents, 18);
        }

        return [
            'pickup' => $pickup,
            'miles' => ['out' => $out, 'in' => $in, 'driven' => $driven, 'allowed' => $allowed, 'extra' => $extraMiles],
            'fuel' => ['out' => $fuelOut, 'in' => $fuelIn, 'missing' => $missing],
            'late_minutes' => $lateMinutes,
            'lines' => $lines,
            'total_cents' => array_sum(array_map(fn ($l) => (int) $l['amount_cents'], $lines)),
        ];
    }

    /** @return array{kind: LineKind, label: string, detail: string, amount_cents: int|null, policy: int|null, status: string} */
    private function line(LineKind $kind, string $label, string $detail, ?int $amount, ?int $policy): array
    {
        $status = $kind === LineKind::Damage
            ? ($amount === null ? 'not_configured' : $this->policy->ruleStatus(18)->value)
            : $this->policy->ruleStatus((int) $policy)->value;

        return ['kind' => $kind, 'label' => $label, 'detail' => $detail, 'amount_cents' => $amount, 'policy' => $policy, 'status' => $status];
    }

    private function int(string $key): ?int
    {
        $v = $this->policy->value($key);

        return is_numeric($v) ? (int) $v : null;
    }

    private function duration(int $minutes): string
    {
        return $minutes >= 120 ? round($minutes / 60, 1).' hours' : "{$minutes} min";
    }
}
