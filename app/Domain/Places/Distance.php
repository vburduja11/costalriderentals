<?php

namespace App\Domain\Places;

use App\Models\ZipCode;
use InvalidArgumentException;

/** Straight-line miles between points or ZIP centres (no paid map service, spec I2). */
final class Distance
{
    private const EARTH_RADIUS_MILES = 3958.8;

    public static function miles(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return self::EARTH_RADIUS_MILES * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public static function betweenZips(string $from, string $to): float
    {
        $zips = ZipCode::whereIn('zip', [$from, $to])->get()->keyBy('zip');
        $a = $zips->get($from) ?? throw new InvalidArgumentException("Unknown ZIP {$from}.");
        $b = $zips->get($to) ?? throw new InvalidArgumentException("Unknown ZIP {$to}.");

        return self::miles((float) $a->latitude, (float) $a->longitude, (float) $b->latitude, (float) $b->longitude);
    }
}
