<?php

namespace App\Domain\Booking;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/** Pickup and return times of one trip, in the app's time zone (Central). */
final readonly class TripWindow
{
    public function __construct(
        public CarbonImmutable $pickupAt,
        public CarbonImmutable $returnAt,
    ) {
        if (! $returnAt->greaterThan($pickupAt)) {
            throw new InvalidArgumentException('The return must be after the pickup.');
        }
    }

    public static function fromLocal(string|DateTimeInterface $pickup, string|DateTimeInterface $return): self
    {
        $tz = (string) config('app.timezone');

        return new self(
            $pickup instanceof DateTimeInterface ? CarbonImmutable::instance($pickup)->setTimezone($tz) : CarbonImmutable::parse($pickup, $tz),
            $return instanceof DateTimeInterface ? CarbonImmutable::instance($return)->setTimezone($tz) : CarbonImmutable::parse($return, $tz),
        );
    }
}
