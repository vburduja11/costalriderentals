<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Payments\CashPayments;
use App\Enums\PaymentStatus;
use App\Enums\StaffRole;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Owner only: void a cash payment entered by mistake. Needs a reason; the money goes back on the balance. */
final class VoidCashPayment
{
    public function run(Payment $payment, User $owner, string $reason): Payment
    {
        if (! $owner->hasRole(StaffRole::Owner->value)) {
            throw new AuthorizationException('Only the owner can void a cash payment.');
        }
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['reason' => 'Give a reason for voiding this cash payment.']);
        }

        DB::transaction(function () use ($payment, $owner, $reason) {
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! $p->isCash() || $p->voided_at !== null) {
                throw ValidationException::withMessages(['reason' => 'This cash payment is already voided.']);
            }
            $r = Reservation::whereKey($p->reservation_id)->lockForUpdate()->firstOrFail();
            $p->update(['status' => PaymentStatus::Canceled, 'voided_at' => now(), 'voided_by' => $owner->id, 'void_reason' => mb_substr($reason, 0, 500)]);
            CashPayments::rebalance($r, $r->paid_cents - $p->captured_cents);

            activity()->performedOn($r)->causedBy($owner)
                ->withProperties(['payment' => $p->id, 'cents' => $p->captured_cents, 'receipt' => $p->receipt_number, 'reason' => $reason])
                ->log('Cash payment voided');
        });

        return $payment->refresh();
    }
}
