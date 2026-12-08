<?php

namespace App\Domain\Booking;

use App\Domain\Places\Distance;
use App\Enums\LocationFeeType;
use App\Enums\LocationType;
use App\Models\DeliveryZone;
use App\Models\DeliveryZoneZip;
use App\Models\Location;
use App\Models\ZipCode;

/**
 * The fee to bring a car to a place, or pick it up there (Policy 26). Hotels and
 * addresses are priced by zone: a ZIP staff put in a zone wins, otherwise the
 * straight-line miles from the office to the ZIP centre pick the ring.
 */
final class DeliveryFeeCalculator
{
    public function delivery(Location $place, ?string $zip = null): DeliveryFee
    {
        return $this->fee($place, $zip, 'delivery_fee_cents');
    }

    public function collection(Location $place, ?string $zip = null): DeliveryFee
    {
        return $this->fee($place, $zip, 'collection_fee_cents');
    }

    /** @param  'delivery_fee_cents'|'collection_fee_cents'  $column */
    private function fee(Location $place, ?string $zip, string $column): DeliveryFee
    {
        return match ($place->fee_type) {
            LocationFeeType::Free => new DeliveryFee(DeliveryFeeStatus::Priced, 0),
            LocationFeeType::Quote => new DeliveryFee(DeliveryFeeStatus::QuoteByPhone),
            LocationFeeType::Flat => $place->{$column} === null
                ? new DeliveryFee(DeliveryFeeStatus::ToBeConfirmed)
                : new DeliveryFee(DeliveryFeeStatus::Priced, $place->{$column}),
            LocationFeeType::Zone => $this->zoneFee($zip, $column),
        };
    }

    /** @param  'delivery_fee_cents'|'collection_fee_cents'  $column */
    private function zoneFee(?string $zip, string $column): DeliveryFee
    {
        if ($zip === null || $zip === '') {
            return new DeliveryFee(DeliveryFeeStatus::NeedsAddress);
        }

        $centre = ZipCode::find($zip);
        if ($centre === null) {
            return new DeliveryFee(DeliveryFeeStatus::NotServed); // not a Florida ZIP
        }

        $miles = $this->milesFromOffice($centre);

        $zone = DeliveryZoneZip::where('zip', $zip)->first()?->zone;
        if ($zone !== null && ! $zone->is_active) {
            $zone = null;
        }

        if ($zone === null && $miles !== null) {
            $zone = DeliveryZone::where('is_active', true)
                ->where('min_miles', '<=', $miles)
                ->where(fn ($query) => $query->whereNull('max_miles')->orWhere('max_miles', '>', $miles))
                ->orderBy('min_miles')
                ->first();
        }

        return match (true) {
            $zone === null => new DeliveryFee(DeliveryFeeStatus::NotServed, miles: $miles),
            $zone->quote_only => new DeliveryFee(DeliveryFeeStatus::QuoteByPhone, zone: $zone, miles: $miles),
            $zone->{$column} === null => new DeliveryFee(DeliveryFeeStatus::ToBeConfirmed, zone: $zone, miles: $miles),
            default => new DeliveryFee(DeliveryFeeStatus::Priced, $zone->{$column}, $zone, $miles),
        };
    }

    private function milesFromOffice(ZipCode $centre): ?float
    {
        $office = Location::where('type', LocationType::Office)->where('is_active', true)
            ->whereNotNull('latitude')->whereNotNull('longitude')->orderBy('sort')->first();

        if ($office === null) {
            return null;
        }

        return round(Distance::miles((float) $office->latitude, (float) $office->longitude, (float) $centre->latitude, (float) $centre->longitude), 2);
    }
}
