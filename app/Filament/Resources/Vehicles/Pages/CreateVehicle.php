<?php

namespace App\Filament\Resources\Vehicles\Pages;

use App\Filament\Resources\Vehicles\VehicleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateVehicle extends CreateRecord
{
    protected static string $resource = VehicleResource::class;

    protected static ?string $title = 'Add vehicle';

    protected static bool $canCreateAnother = false;

    protected function afterCreate(): void
    {
        EditVehicle::keepOneMainPhoto($this->record ?? throw new \LogicException('No vehicle was created.'));
    }

    protected function getRedirectUrl(): string
    {
        return VehicleResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
