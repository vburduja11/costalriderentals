<?php

namespace App\Domain\Booking;

use App\Models\ReservationHold;
use Carbon\CarbonImmutable;
use Throwable;

/** Prices a hold as the customer has built it so far (steps 2–4 and the summary). */
final class HoldQuote
{
    public function __construct(private readonly PriceQuoter $quoter) {}

    public function for(ReservationHold $hold): Quote
    {
        $hold->loadMissing(['vehicleClass', 'pickupPlace', 'returnPlace']);
        $window = TripWindow::fromLocal($hold->pickup_at, $hold->return_at);

        return $this->quoter->quote(new QuoteRequest(
            vehicleClass: $hold->vehicleClass,
            window: $window,
            pickupPlace: $hold->pickupPlace,
            returnPlace: $hold->returnPlace ?? $hold->pickupPlace,
            pickupZip: $hold->pickup_zip,
            returnZip: $hold->return_location_id === null ? $hold->pickup_zip : $hold->return_zip,
            addons: $hold->addonQuantities(),
            additionalDrivers: count(self::additionalDrivers($hold)),
            youngestDriverAge: self::youngestAge($hold, $window->pickupAt),
        ));
    }

    /** @return list<array<string, mixed>> */
    public static function additionalDrivers(ReservationHold $hold): array
    {
        $drivers = $hold->details['drivers'] ?? [];

        return is_array($drivers) ? array_values(array_filter($drivers, 'is_array')) : [];
    }

    /** Age on the pickup day of the youngest driver entered so far, or null before step 3. */
    public static function youngestAge(ReservationHold $hold, CarbonImmutable $on): ?int
    {
        $births = [];
        foreach ([$hold->details['renter'] ?? [], ...self::additionalDrivers($hold)] as $person) {
            if (is_array($person) && ! empty($person['dob'])) {
                try {
                    $births[] = (int) CarbonImmutable::parse((string) $person['dob'])->diffInYears($on);
                } catch (Throwable) {
                    // An unreadable date is caught by the form; ignore it here.
                }
            }
        }

        return $births === [] ? null : min($births);
    }
}
