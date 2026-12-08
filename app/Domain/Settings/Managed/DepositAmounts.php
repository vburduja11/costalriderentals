<?php

namespace App\Domain\Settings\Managed;

use App\Filament\Resources\VehicleClasses\VehicleClassResource;
use App\Models\VehicleClass;

/** Policy 8: the deposit hold for each active vehicle type. */
final class DepositAmounts implements ManagedSetting
{
    public function screen(): string
    {
        return 'Fleet › Vehicle types';
    }

    public function url(): string
    {
        return VehicleClassResource::getUrl();
    }

    public function missing(): array
    {
        $active = VehicleClass::where('is_active', true)->get();

        if ($active->isEmpty()) {
            return ['Add at least one vehicle type on Fleet › Vehicle types.'];
        }

        return array_values($active->whereNull('deposit_cents')
            ->map(fn (VehicleClass $c) => "{$c->name} has no deposit yet (Fleet › Vehicle types).")
            ->all());
    }

    public function summary(): string
    {
        $active = VehicleClass::where('is_active', true)->get();
        $without = $active->whereNull('deposit_cents')->count();

        return trans_choice(':count vehicle type|:count vehicle types', $active->count())
            .($without ? ", {$without} without a deposit" : ', each with a deposit');
    }

    /** @return array<array-key, mixed> */
    public function snapshot(): array
    {
        return VehicleClass::where('is_active', true)->orderBy('slug')->pluck('deposit_cents', 'slug')->all();
    }
}
