<?php

namespace App\Domain\Refunds\Actions;

use App\Enums\PaymentStatus;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\StaffPermission;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts a refund on the "Refunds to send" list. The amount is spread over the booking's
 * payments, newest first, because each Stripe refund goes back to one charge.
 */
final class RequestRefund
{
    /** @return Collection<int, Refund> */
    public function run(Reservation $reservation, int $cents, RefundReason $reason, ?string $note = null, ?User $staff = null): Collection
    {
        if ($staff !== null && ! $staff->can(StaffPermission::ManageDepositsAndRefunds->value)) {
            throw new AuthorizationException('You can not refund payments.');
        }

        return DB::transaction(function () use ($reservation, $cents, $reason, $note, $staff) {
            /** @var Collection<int, Payment> $payments */
            $payments = $reservation->payments()->where('status', PaymentStatus::Succeeded)->where('captured_cents', '>', 0)
                ->whereNotNull('stripe_payment_intent_id')->lockForUpdate()->latest('id')->get();
            $available = $payments->sum(fn (Payment $p) => $p->refundableCents());
            if ($cents <= 0 || $cents > $available) {
                throw ValidationException::withMessages(['amount' => 'Refund between $0.01 and '.Money::format($available).' (what was paid and not refunded yet).']);
            }

            $left = $cents;
            $refunds = new Collection;
            foreach ($payments as $payment) {
                $part = min($left, $payment->refundableCents());
                if ($part <= 0) {
                    continue;
                }
                $refunds->push(Refund::create([
                    'payment_id' => $payment->id, 'reservation_id' => $reservation->id, 'amount_cents' => $part,
                    'reason' => $reason, 'note' => $note, 'requested_by' => $staff?->id, 'status' => RefundStatus::Pending,
                ]));
                $left -= $part;
                if ($left === 0) {
                    break;
                }
            }

            return $refunds;
        });
    }
}
