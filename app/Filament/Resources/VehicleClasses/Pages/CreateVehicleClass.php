<?php

namespace App\Filament\Resources\VehicleClasses\Pages;

use App\Filament\Resources\VehicleClasses\VehicleClassResource;
use Filament\Resources\Pages\CreateRecord;

class CreateVehicleClass extends CreateRecord
{
    protected static string $resource = VehicleClassResource::class;

    protected static bool $canCreateAnother = false;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl();
    }
}
