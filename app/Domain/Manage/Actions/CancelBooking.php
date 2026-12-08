<?php

namespace App\Domain\Manage\Actions;

use App\Domain\Deposits\Actions\SettleDeposit;
use App\Domain\Payments\Actions\ExpireUnpaidBookings;
use App\Domain\Refunds\Actions\RequestRefund;
use App\Domain\Refunds\RefundPolicy;
use App\Enums\BookingChangeStatus;
use App\Enums\DepositStatus;
use App\Enums\InspectionStatus;
use App\Enums\RefundReason;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Mail\BookingCancelled;
use App\Models\Reservation;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a booking before pickup. The refund comes from rule 23 (or is typed by staff); it goes on
 * "Refunds to send". While rule 23 is not approved nobody is promised an amount: staff are told to decide.
 */
final class CancelBooking
{
    public function __construct(private RefundPolicy $refunds) {}

    /** What the renter would get back if they cancelled now; null when rule 23 is not approved. */
    public function refundIfCancelledNow(Reservation $reservation): ?int
    {
        return $this->refunds->forCancellation($reservation, now());
    }

    /** @param  int|null  $refundCents  staff only: the amount to refund instead of rule 23 */
    public function run(Reservation $reservation, string $reason, ?User $staff = null, ?int $refundCents = null): ?int
    {
        if ($staff !== null && ! $staff->can(StaffPermission::ManageBookings->value)) {
            throw new AuthorizationException('You can not cancel bookings.');
        }
        if (! in_array($reservation->status, [ReservationStatus::PendingPayment, ReservationStatus::Confirmed], true)) {
            throw ValidationException::withMessages(['cancel' => 'Only a booking that has not been picked up can be cancelled.']);
        }
        $refund = $staff !== null && $refundCents !== null ? $refundCents : $this->refunds->forCancellation($reservation, now());

        DB::transaction(function () use ($reservation, $reason) {
            $reservation->update([
                'status' => ReservationStatus::Cancelled, 'cancelled_at' => now(),
                'cancellation_reason' => mb_substr($reason, 0, 250), 'balance_cents' => 0,
            ]);
            $reservation->bookingChanges()->where('status', BookingChangeStatus::AwaitingPayment)->update(['status' => BookingChangeStatus::Abandoned]);
            $reservation->inspections()->where('status', InspectionStatus::ToDo)->delete();
        });
        foreach ($reservation->deposits()->whereIn('status', [DepositStatus::Scheduled, DepositStatus::Held])->get() as $deposit) {
            app(SettleDeposit::class)->release($deposit, null, 'Booking cancelled.');
        }
        app(ExpireUnpaidBookings::class)->cancelOpenIntents($reservation);

        if ($refund !== null && $refund > 0) {
            app(RequestRefund::class)->run($reservation->refresh(), min($refund, $this->refunds->refundable($reservation)), RefundReason::Cancellation, $reason);
        } elseif ($refund === null && $this->refunds->refundable($reservation) > 0) {
            // Rule 23 not approved: tell the office to decide the refund by hand.
            $staffToTell = User::permission(StaffPermission::ManageDepositsAndRefunds->value)->where('is_active', true)->get();
            Notification::make()->warning()->title("#{$reservation->number} was cancelled: decide the refund")
                ->body('The cancellation rule (rule 23) is not approved yet, so no refund amount was set. Use Refund on Payments & deposits.')
                ->actions([Action::make('open')->label('Open booking')->url(ReservationResource::getUrl('view', ['record' => $reservation]))->markAsRead()])
                ->sendToDatabase($staffToTell);
        }
        if ($reservation->customer !== null) {
            Mail::to($reservation->customer->email)->queue(new BookingCancelled($reservation->id, $refund));
        }

        return $refund;
    }
}
