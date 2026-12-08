<?php

namespace App\Domain\Booking\Actions;

use App\Domain\Booking\AvailabilityService;
use App\Domain\Booking\HoldExpired;
use App\Domain\Booking\NotAvailable;
use App\Domain\Booking\TripWindow;
use App\Models\Addon;
use App\Models\ReservationHold;
use Illuminate\Support\Facades\DB;

/**
 * Step 2: sets the extras kept with a hold. Like PlaceHold, the extras rows are
 * locked FOR UPDATE and stock is counted again (leaving out this hold's own
 * extras), so the same unit is never promised twice.
 */
final class ChangeHoldExtras
{
    public function __construct(private readonly AvailabilityService $availability) {}

    /** @param  array<int|string, int|string|null>  $addons  addon id => quantity */
    public function run(ReservationHold $hold, array $addons): ReservationHold
    {
        $wanted = [];
        foreach ($addons as $id => $qty) {
            if ((int) $qty > 0) {
                $wanted[(int) $id] = (int) $qty;
            }
        }
        ksort($wanted);

        return DB::transaction(function () use ($hold, $wanted) {
            $locked = ReservationHold::whereKey($hold->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isLive()) {
                throw new HoldExpired;
            }

            $window = TripWindow::fromLocal($locked->pickup_at, $locked->return_at);
            $extras = Addon::whereIn('id', array_keys($wanted))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($wanted as $id => $qty) {
                $addon = $extras->get($id);
                if ($addon === null || ! $addon->is_active) {
                    throw new NotAvailable('That extra is no longer offered.');
                }
                if ($qty > $addon->max_per_reservation) {
                    throw new NotAvailable("You can add up to {$addon->max_per_reservation} {$addon->name}.");
                }
                $free = $this->availability->freeUnits($addon, $window, $locked);
                if ($free !== null && $qty > $free) {
                    throw new NotAvailable($free === 0 ? "{$addon->name} is not available for those dates." : "Only {$free} {$addon->name} left for those dates.");
                }
            }

            $locked->update(['addons' => $wanted === [] ? null : $wanted]);

            return $locked;
        });
    }
}
