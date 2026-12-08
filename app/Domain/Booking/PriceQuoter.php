<?php

namespace App\Domain\Booking;

use App\Domain\Settings\Policy;
use App\Domain\Settings\SettingStatus;
use App\Enums\AddonPricingModel;
use App\Enums\FeePer;
use App\Models\Addon;
use App\Models\Fee;
use App\Models\Location;
use App\Models\TaxRate;
use App\Support\Money;
use InvalidArgumentException;

/**
 * Prices a trip from the current settings (spec I9 "PriceQuote"). Every policy
 * value comes from Policy or the managed tables; nothing is assumed. A missing
 * value leaves its line without a price and adds a note to pending().
 */
final class PriceQuoter
{
    /** @var list<QuoteLine> */
    private array $lines = [];

    /** @var list<string> */
    private array $pending = [];

    /** @var list<string> values not set at all: the trip can't be charged until they are */
    private array $missing = [];

    public function __construct(
        private readonly Policy $policy,
        private readonly DeliveryFeeCalculator $delivery,
    ) {}

    public function quote(QuoteRequest $request): Quote
    {
        $this->lines = [];
        $this->pending = [];
        $this->missing = [];

        $grace = $this->policy->value('trip.late_grace_minutes');
        $days = BillableDays::for($request->window, is_numeric($grace) ? (int) $grace : 0);

        $this->rental($request, $days);
        $this->addons($request, $days);
        $this->deliveries($request);
        $this->additionalDrivers($request, $days);
        $this->underage($request, $days);
        $this->fees($days);
        $this->taxes();

        return new Quote($days, $this->lines, array_values(array_unique($this->pending)), array_values(array_unique($this->missing)));
    }

    private function rental(QuoteRequest $request, int $days): void
    {
        $class = $request->vehicleClass;
        $daily = $class->daily_rate_cents;
        $weekly = $class->weeklyRateCents();
        $weeks = intdiv($days, 7);
        $rest = $days % 7;

        $amount = $weeks * $weekly + min($rest * $daily, $weekly);

        $description = $weeks === 0
            ? "{$class->name} · ".$this->days($days).' × '.Money::format($daily)
            : "{$class->name} · ".$this->plural($weeks, 'week').($rest ? ' + '.$this->days($rest) : '');

        $this->lines[] = new QuoteLine(LineKind::Rental, $description, $amount, taxable: true, quantity: $days, unitCents: $weeks === 0 ? $daily : null);
    }

    private function addons(QuoteRequest $request, int $days): void
    {
        $wanted = array_filter($request->addons, fn ($qty) => $qty > 0);
        if ($wanted === []) {
            return;
        }

        $status = $this->policy->status('booking.addon_prices');
        $addons = Addon::whereIn('id', array_keys($wanted))->orderBy('sort')->orderBy('name')->get();

        foreach ($addons as $addon) {
            $qty = (int) $wanted[$addon->id];
            if ($qty > $addon->max_per_reservation) {
                throw new InvalidArgumentException("At most {$addon->max_per_reservation} {$addon->name} per booking.");
            }

            $description = $addon->name.($qty > 1 ? " × {$qty}" : '');

            if ($addon->price_cents === null || $addon->pricing_model === null) {
                $this->lines[] = new QuoteLine(LineKind::Addon, $description, null, $addon->taxable, SettingStatus::PriceToBeConfirmed, $qty, addonId: $addon->id);
                $this->missing("{$addon->name}: price to be confirmed.");

                continue;
            }

            $each = $addon->pricing_model === AddonPricingModel::PerDay ? $addon->price_cents * $days : $addon->price_cents;
            if ($addon->max_charge_cents !== null) {
                $each = min($each, $addon->max_charge_cents);
            }

            $this->lines[] = new QuoteLine(LineKind::Addon, $description, $each * $qty, $addon->taxable, $status, $qty, $addon->price_cents, $addon->id);
            $this->needsApproval($status, 'Extras prices need the owner’s approval.');
        }
    }

    private function deliveries(QuoteRequest $request): void
    {
        $status = $this->policy->status('booking.delivery_zones');

        foreach ([
            [LineKind::Delivery, $request->pickupPlace, $request->pickupZip, 'Delivery'],
            [LineKind::Collection, $request->returnPlace, $request->returnZip, 'Collection'],
        ] as [$kind, $place, $zip, $word]) {
            if (! $place instanceof Location) {
                continue;
            }

            $fee = $kind === LineKind::Delivery ? $this->delivery->delivery($place, $zip) : $this->delivery->collection($place, $zip);
            $description = "{$word} · {$place->name}".($fee->zone ? " ({$fee->zone->name})" : '');

            if ($fee->status === DeliveryFeeStatus::Priced && $fee->cents > 0) {
                $this->lines[] = new QuoteLine($kind, $description, $fee->cents, true, $status);
                $this->needsApproval($status, 'Delivery prices need the owner’s approval.');
            }

            if ($fee->status === DeliveryFeeStatus::ToBeConfirmed) {
                $this->lines[] = new QuoteLine($kind, $description, null, true, SettingStatus::PriceToBeConfirmed);
            }

            $note = match ($fee->status) {
                DeliveryFeeStatus::Priced => null,
                DeliveryFeeStatus::ToBeConfirmed => "{$word} fee to be confirmed.",
                DeliveryFeeStatus::QuoteByPhone => "{$word} to {$place->name} is quoted by phone.",
                DeliveryFeeStatus::NotServed => 'We do not offer '.mb_strtolower($word).' to that address.',
                DeliveryFeeStatus::NeedsAddress => 'Add the address to see the '.mb_strtolower($word).' fee.',
            };
            if ($note !== null) {
                $this->missing($note);
            }
        }
    }

    private function additionalDrivers(QuoteRequest $request, int $days): void
    {
        if ($request->additionalDrivers < 1) {
            return;
        }

        $fee = $this->policy->value('drivers.additional_driver_fee');
        $per = $this->policy->value('drivers.additional_driver_fee_per');
        $status = $this->policy->ruleStatus(3);
        $description = 'Additional driver'.($request->additionalDrivers > 1 ? " × {$request->additionalDrivers}" : '');

        if (! is_numeric($fee) || ! in_array($per, ['day', 'trip'], true)) {
            $this->lines[] = new QuoteLine(LineKind::AdditionalDriver, $description, null, true, SettingStatus::PriceToBeConfirmed, $request->additionalDrivers);
            $this->missing('Additional driver fee is not set yet.');

            return;
        }

        $amount = (int) $fee * $request->additionalDrivers * ($per === 'day' ? $days : 1);
        $this->lines[] = new QuoteLine(LineKind::AdditionalDriver, $description, $amount, true, $status, $request->additionalDrivers, (int) $fee);
        $this->needsApproval($status, 'The additional driver fee needs the owner’s approval.');
    }

    private function underage(QuoteRequest $request, int $days): void
    {
        if ($request->youngestDriverAge === null || $request->youngestDriverAge >= 25) {
            return;
        }

        $enabled = $this->policy->value('drivers.under_25_surcharge_enabled');
        if ($enabled === false) {
            return;
        }

        $fee = $this->policy->value('drivers.under_25_surcharge');
        $per = $this->policy->value('drivers.under_25_surcharge_per');

        if ($enabled !== true || ! is_numeric($fee) || ! in_array($per, ['day', 'trip'], true)) {
            $this->lines[] = new QuoteLine(LineKind::Underage, 'Driver under 25', null, true, SettingStatus::NeedsClientApproval);
            $this->missing('Under-25 surcharge is not decided yet.');

            return;
        }

        $status = $this->policy->ruleStatus(2);
        $this->lines[] = new QuoteLine(LineKind::Underage, 'Driver under 25', (int) $fee * ($per === 'day' ? $days : 1), true, $status, unitCents: (int) $fee);
        $this->needsApproval($status, 'The under-25 surcharge needs the owner’s approval.');
    }

    private function fees(int $days): void
    {
        $status = $this->policy->status('money.taxes_and_fees');

        foreach (Fee::where('is_active', true)->orderBy('sort')->orderBy('id')->get() as $fee) {
            $times = $fee->per === FeePer::Day ? $days : 1;
            $description = $fee->label.($fee->per === FeePer::Day ? ' · '.$this->days($days).' × '.Money::format($fee->amount_cents) : '');

            $this->lines[] = new QuoteLine(LineKind::Surcharge, $description, $fee->amount_cents * $times, $fee->taxable, $status, $times, $fee->amount_cents);
            $this->needsApproval($status, 'Taxes and fees need the owner’s approval.');
        }
    }

    /** Each rate on the taxable lines it applies to, rounded half up to the cent. */
    private function taxes(): void
    {
        $rates = TaxRate::where('is_active', true)->orderBy('sort')->orderBy('id')->get();
        if ($rates->isEmpty()) {
            $this->missing('Taxes and fees are not set yet.');

            return;
        }

        $status = $this->policy->status('money.taxes_and_fees');
        $taxable = array_values(array_filter($this->lines, fn (QuoteLine $l) => $l->taxable && $l->amountCents !== null));

        foreach ($rates as $rate) {
            $kinds = $rate->applies_to ?: null;
            $base = array_sum(array_map(
                fn (QuoteLine $l) => $kinds === null || in_array($l->kind->value, $kinds, true) ? (int) $l->amountCents : 0,
                $taxable,
            ));

            $amount = intdiv($base * $rate->rate_bps + 5000, 10000);
            $this->lines[] = new QuoteLine(LineKind::Tax, "{$rate->name} ({$rate->percentLabel()})", $amount, false, $status, unitCents: $base);
            $this->needsApproval($status, 'Taxes and fees need the owner’s approval.');
        }
    }

    private function missing(string $message): void
    {
        $this->pending[] = $message;
        $this->missing[] = $message;
    }

    private function needsApproval(SettingStatus $status, string $message): void
    {
        if (! $status->isApproved()) {
            $this->pending[] = $message;
        }
    }

    private function days(int $n): string
    {
        return $this->plural($n, 'day');
    }

    private function plural(int $n, string $word): string
    {
        return $n.' '.$word.($n === 1 ? '' : 's');
    }
}
