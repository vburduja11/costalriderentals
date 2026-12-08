<?php

namespace App\Domain\Booking;

use App\Models\DeliveryZone;

final readonly class DeliveryFee
{
    public function __construct(
        public DeliveryFeeStatus $status,
        public ?int $cents = null,
        public ?DeliveryZone $zone = null,
        public ?float $miles = null,
    ) {}
}
