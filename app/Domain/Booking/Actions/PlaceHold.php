<?php

namespace App\Domain\Booking\Actions;

use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\NotAvailable;
use App\Domain\Booking\TripWindow;
use App\Domain\Settings\Policy;
use App\Models\Addon;
use App\Models\ReservationHold;
use App\Models\VehicleClass;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Keeps a car (and its extras) for a customer while they check out. MySQL has no
 * range-exclusion constraint, so the class row (and the extras rows) are locked
 * FOR UPDATE, availability is checked again, then the hold is written (spec I2).
 * Two customers racing for the last car queue on the lock; only one wins.
 */
final class PlaceHold
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly Policy $policy,
    ) {}

    /**
     * @param  array<int, int>  $addons  addon id => quantity
     * @param  array<string, mixed>  $trip  where the customer picks up and returns (place ids, ZIPs, addresses)
     */
    public function run(VehicleClass $class, TripWindow $window, array $addons = [], array $trip = []): ReservationHold
    {
        $addons = array_filter(array_map('intval', $addons), fn (int $qty) => $qty > 0);
        ksort($addons);

        $minutes = $this->policy->value('system.checkout_hold_minutes');
        if (! is_numeric($minutes) || (int) $minutes < 1) {
            throw new LogicException('Set the checkout hold time (system.checkout_hold_minutes).');
        }

        return DB::transaction(function () use ($class, $window, $addons, $minutes, $trip) {
            $locked = VehicleClass::whereKey($class->id)->lockForUpdate()->firstOrFail();
            $extras = Addon::whereIn('id', array_keys($addons))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($addons as $id => $qty) {
                $addon = $extras->get($id);
                if ($addon === null || ! $addon->is_active) {
                    throw new NotAvailable('That extra is no longer offered.');
                }
                if ($qty > $addon->max_per_reservation) {
                    throw new NotAvailable("You can add up to {$addon->max_per_reservation} {$addon->name}.");
                }
                $free = $this->availability->freeUnits($addon, $window);
                if ($free !== null && $qty > $free) {
                    throw new NotAvailable("Only {$free} {$addon->name} left for those dates.");
                }
            }

            if ($this->availability->freeCars($locked, $window) < 1) {
                throw new NotAvailable("Sorry, that {$locked->name} was just booked for those dates.");
            }

            $this->pauseForRaceTest();

            return ReservationHold::create([
                ...array_intersect_key($trip, array_flip(['pickup_location_id', 'return_location_id', 'pickup_zip', 'return_zip', 'pickup_address', 'return_address'])),
                'vehicle_class_id' => $locked->id,
                'pickup_at' => $window->pickupAt,
                'return_at' => $window->returnAt,
                'addons' => $addons === [] ? null : $addons,
                'expires_at' => now()->addMinutes((int) $minutes),
            ]);
        });
    }

    private function pauseForRaceTest(): void
    {
        $ms = (int) config('booking.test_pause_ms');
        if ($ms > 0 && app()->environment('testing')) {
            usleep($ms * 1000);
        }
    }
}
