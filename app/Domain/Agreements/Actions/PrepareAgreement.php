<?php

namespace App\Domain\Agreements\Actions;

use App\Domain\Agreements\AgreementSnapshot;
use App\Domain\Agreements\DefaultTerms;
use App\Enums\AgreementStatus;
use App\Enums\ReservationStatus;
use App\Models\Agreement;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The agreement for a reservation: returns the one in force, or creates the next version
 * from the active terms. Created ready to sign; the data is frozen only at signing.
 */
final class PrepareAgreement
{
    public function run(Reservation $reservation, ?User $staff = null): Agreement
    {
        if (! in_array($reservation->status, [ReservationStatus::Confirmed, ReservationStatus::CheckedOut], true)) {
            throw new LogicException('Only confirmed bookings get a rental agreement.');
        }

        return DB::transaction(function () use ($reservation, $staff) {
            Reservation::query()->whereKey($reservation->id)->lockForUpdate()->first();
            if ($current = $reservation->currentAgreement()) {
                return $current;
            }
            $version = (int) $reservation->agreements()->max('version') + 1;

            return $reservation->agreements()->create([
                'number' => AgreementSnapshot::agreementNumber($reservation, $version),
                'version' => $version,
                'agreement_template_id' => DefaultTerms::ensureActive()->id,
                'status' => AgreementStatus::ReadyToSign,
                'created_by' => $staff?->id,
            ]);
        });
    }
}
