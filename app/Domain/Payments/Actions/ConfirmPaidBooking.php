<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Agreements\Actions\PrepareAgreement;
use App\Domain\Inspections\Actions\ScheduleInspection;
use App\Enums\InspectionType;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\ReservationHold;

/** A "Waiting for payment" booking is paid: confirm it, free the checkout hold, prepare the agreement and pickup. */
final class ConfirmPaidBooking
{
    public function run(Reservation $reservation): void
    {
        $reservation->fill(['status' => ReservationStatus::Confirmed, 'confirmed_at' => now(), 'payment_expires_at' => null])->save();
        ReservationHold::where('reservation_id', $reservation->id)->whereNull('released_at')->update(['released_at' => now()]);
        // "Agreement created · from booking": ready to sign online or at the counter.
        app(PrepareAgreement::class)->run($reservation);
        app(ScheduleInspection::class)->run($reservation, InspectionType::Pickup);
    }
}
