<?php

namespace App\Domain\Reservations\Actions;

use App\Domain\Deposits\Actions\SettleDeposit;
use App\Domain\Payments\Actions\ExpireUnpaidBookings;
use App\Enums\DepositStatus;
use App\Enums\InspectionStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The renter never came. Frees the car and releases any deposit hold. There is no no-show rule
 * among the 27, so nothing is refunded or kept automatically: staff decide on Payments & deposits.
 */
final class MarkNoShow
{
    public function run(Reservation $reservation, User $staff, ?string $note = null): Reservation
    {
        if (! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not mark no-shows.');
        }
        DB::transaction(function () use ($reservation, $staff, $note) {
            $locked = Reservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ReservationStatus::Confirmed) {
                throw ValidationException::withMessages(['status' => 'Only a confirmed booking that has not gone out can be a no-show.']);
            }
            if ($locked->pickup_at->isFuture()) {
                throw ValidationException::withMessages(['status' => 'The pickup time has not come yet.']);
            }
            $locked->update([
                'status' => ReservationStatus::NoShow, 'cancelled_at' => now(), 'cancelled_by' => $staff->id,
                'cancellation_reason' => trim('No-show. '.($note ?? '')),
            ]);
            $locked->inspections()->where('status', InspectionStatus::ToDo)->delete();
        });
        foreach ($reservation->deposits()->whereIn('status', [DepositStatus::Scheduled, DepositStatus::Held])->get() as $deposit) {
            // Releasing gives the renter's money back, so any clerk's no-show may do it (as on cancel).
            app(SettleDeposit::class)->release($deposit, null, 'No-show (marked by '.$staff->name.').');
        }
        app(ExpireUnpaidBookings::class)->cancelOpenIntents($reservation);

        return $reservation->refresh();
    }
}
