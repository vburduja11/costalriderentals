<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Settings\Policy;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\ReservationHold;
use Illuminate\Support\Facades\DB;

/**
 * The customer went back from the payment step to change their trip: the unpaid
 * booking is cancelled and the hold takes the car back in the same transaction,
 * so nobody else can slip in between. Not possible once money is moving.
 */
final class ReopenHold
{
    public const REASON = 'Changed before paying';

    public function __construct(
        private readonly ExpireUnpaidBookings $expire,
        private readonly Policy $policy,
    ) {}

    public function run(ReservationHold $hold): bool
    {
        $reservation = $hold->reservation_id ? Reservation::find($hold->reservation_id) : null;
        if ($reservation === null || $reservation->status !== ReservationStatus::PendingPayment) {
            return false;
        }
        if (! $this->expire->cancelOpenIntents($reservation)) {
            return false;
        }

        return DB::transaction(function () use ($hold, $reservation) {
            $locked = Reservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ReservationStatus::PendingPayment) {
                return false;
            }
            $locked->update(['status' => ReservationStatus::Cancelled, 'cancelled_at' => now(), 'cancellation_reason' => self::REASON, 'payment_expires_at' => null]);
            $hold->update([
                'reservation_id' => null,
                'released_at' => null,
                'expires_at' => now()->addMinutes(max(1, (int) $this->policy->value('system.checkout_hold_minutes'))),
            ]);

            return true;
        });
    }
}
