<?php

namespace App\Domain\Settings\Managed;

use App\Enums\LocationFeeType;
use App\Filament\Pages\Settings\DeliveryZones;
use App\Models\DeliveryZone;
use App\Models\Location;

/** Policy 26: flat place fees and the fee of each delivery zone. */
final class DeliveryPrices implements ManagedSetting
{
    public function screen(): string
    {
        return 'Settings › Delivery & collection';
    }

    public function url(): string
    {
        return DeliveryZones::getUrl();
    }

    public function missing(): array
    {
        $places = Location::where('is_active', true)->where('fee_type', LocationFeeType::Flat)->get()
            ->filter(fn (Location $l) => $l->delivery_fee_cents === null || $l->collection_fee_cents === null)
            ->map(fn (Location $l) => "{$l->name} needs its delivery and collection fee.");

        $zones = DeliveryZone::where('is_active', true)->where('quote_only', false)->get()
            ->filter(fn (DeliveryZone $z) => $z->delivery_fee_cents === null || $z->collection_fee_cents === null)
            ->map(fn (DeliveryZone $z) => "{$z->name} needs its delivery and collection fee.");

        return array_values($places->concat($zones)->all());
    }

    public function summary(): string
    {
        $missing = count($this->missing());

        return trans_choice(':count delivery zone|:count delivery zones', DeliveryZone::where('is_active', true)->count())
            .($missing ? ", {$missing} fees still to set" : ', all fees set');
    }

    /** @return array<array-key, mixed> */
    public function snapshot(): array
    {
        return [
            'places' => Location::where('is_active', true)->orderBy('sort')->get()
                ->map(fn (Location $l) => $l->only(['name', 'fee_type', 'delivery_fee_cents', 'collection_fee_cents']))->all(),
            'zones' => DeliveryZone::where('is_active', true)->orderBy('min_miles')->get()
                ->map(fn (DeliveryZone $z) => $z->only(['name', 'min_miles', 'max_miles', 'delivery_fee_cents', 'collection_fee_cents', 'after_hours_fee_cents', 'quote_only']))->all(),
        ];
    }
}
