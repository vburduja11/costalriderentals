<?php

namespace App\Domain\Reservations\Actions;

use App\Domain\Booking\LineKind;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Add charge" on the workspace: a one-off line (late return, cleaning, fuel, tolls…) added to the
 * bill and the balance. Staff type the amount; no fee is invented. Added without tax, like the
 * return charges, until the client confirms which of these are taxable.
 */
final class AddCharge
{
    public const KINDS = [LineKind::LateReturn, LineKind::Cleaning, LineKind::Fuel, LineKind::Mileage, LineKind::Damage, LineKind::Other];

    public function run(Reservation $reservation, LineKind $kind, string $description, int $cents, User $staff): Reservation
    {
        if (! $staff->can(StaffPermission::TakePayments->value)) {
            throw new AuthorizationException('You can not add charges.');
        }
        if (! in_array($kind, self::KINDS, true)) {
            throw ValidationException::withMessages(['charge' => 'Pick what the charge is for.']);
        }
        if ($cents <= 0) {
            throw ValidationException::withMessages(['charge' => 'Enter an amount above zero.']);
        }
        if (in_array($reservation->status, [ReservationStatus::Cancelled, ReservationStatus::NoShow, ReservationStatus::PendingPayment], true)) {
            throw ValidationException::withMessages(['charge' => 'Charges can only be added to a confirmed or rented booking.']);
        }

        return DB::transaction(function () use ($reservation, $kind, $description, $cents, $staff) {
            $r = Reservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            $r->lines()->create([
                'kind' => $kind, 'description' => trim($kind->label().' · '.trim($description), ' ·'), 'quantity' => 1,
                'unit_cents' => $cents, 'amount_cents' => $cents, 'taxable' => false, 'sort' => (int) $r->lines()->max('sort') + 1,
            ]);
            $r->update(['total_cents' => $r->total_cents + $cents, 'balance_cents' => $r->balance_cents + $cents]);
            activity()->performedOn($r)->causedBy($staff)->withProperties(['kind' => $kind->value, 'cents' => $cents])->log('Charge added');

            return $r;
        });
    }
}
