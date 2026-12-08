<?php

namespace App\Domain\Booking;

use App\Models\Location;
use App\Models\VehicleClass;

final readonly class QuoteRequest
{
    /**
     * @param  array<int, int>  $addons  addon id => quantity
     */
    public function __construct(
        public VehicleClass $vehicleClass,
        public TripWindow $window,
        public ?Location $pickupPlace = null,
        public ?Location $returnPlace = null,
        public ?string $pickupZip = null,
        public ?string $returnZip = null,
        public array $addons = [],
        public int $additionalDrivers = 0,
        public ?int $youngestDriverAge = null,
    ) {}
}
