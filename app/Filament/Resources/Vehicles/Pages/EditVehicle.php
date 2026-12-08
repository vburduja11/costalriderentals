<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Filament\Resources\Vehicles\VehicleResource;
use App\Models\Vehicle;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditVehicle extends EditRecord
{
    protected static string $resource = VehicleResource::class;

    protected function afterSave(): void
    {
        self::keepOneMainPhoto($this->getRecord());
    }

    /** Exactly one main photo when there are any: the first one ticked, else the first one. */
    public static function keepOneMainPhoto(Model $vehicle): void
    {
        /** @var Vehicle $vehicle */
        $photos = $vehicle->photos()->get();
        if ($photos->isEmpty()) {
            return;
        }

        $main = $photos->firstWhere('is_primary', true) ?? $photos->first();
        $vehicle->photos()->whereKeyNot($main->id)->where('is_primary', true)->update(['is_primary' => false]);
        if (! $main->is_primary) {
            $main->update(['is_primary' => true]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return VehicleResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
