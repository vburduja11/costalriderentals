<?php

namespace App\Filament\Resources\VehicleClasses\Pages;

use App\Filament\Resources\VehicleClasses\VehicleClassResource;
use Filament\Resources\Pages\EditRecord;

class EditVehicleClass extends EditRecord
{
    protected static string $resource = VehicleClassResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl();
    }
}
