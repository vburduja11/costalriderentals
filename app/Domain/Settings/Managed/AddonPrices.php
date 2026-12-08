<?php

namespace App\Domain\Settings\Managed;

use App\Filament\Resources\Addons\AddonResource;
use App\Models\Addon;

/** Policy 25: the price and pricing model (per day / per trip) of each active extra. */
final class AddonPrices implements ManagedSetting
{
    public function screen(): string
    {
        return 'Extras & Equipment';
    }

    public function url(): string
    {
        return AddonResource::getUrl();
    }

    public function missing(): array
    {
        $active = Addon::active()->get();

        if ($active->isEmpty()) {
            return ['Add at least one extra on Extras & Equipment.'];
        }

        return array_values($active->filter(fn (Addon $a) => $a->price_cents === null || $a->pricing_model === null)
            ->map(fn (Addon $a) => "{$a->name} needs a price and per day / per trip (Extras & Equipment).")
            ->all());
    }

    public function summary(): string
    {
        $active = Addon::active()->get();
        $open = $active->filter(fn (Addon $a) => $a->price_cents === null || $a->pricing_model === null)->count();

        return trans_choice(':count extra|:count extras', $active->count()).($open ? ", {$open} without a price" : ', all priced');
    }

    /** @return array<array-key, mixed> */
    public function snapshot(): array
    {
        return Addon::active()->orderBy('slug')->get()->mapWithKeys(fn (Addon $a) => [$a->slug => [
            'price_cents' => $a->price_cents,
            'pricing_model' => $a->pricing_model?->value,
            'max_charge_cents' => $a->max_charge_cents,
        ]])->all();
    }
}
