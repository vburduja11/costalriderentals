<?php

namespace App\Domain\Deposits\Actions;

use App\Enums\DepositStatus;
use App\Enums\PaymentStatus;
use App\Models\Deposit;
use App\Models\Payment;

/**
 * Keeps the deposit in step with its PaymentIntent (after placing it, and on Stripe webhooks).
 * Keeping and releasing set their own final state; this only moves holds that are still open.
 */
final class SyncDeposit
{
    public function fromPayment(Payment $payment): ?Deposit
    {
        $deposit = Deposit::where('payment_id', $payment->id)->first();
        if ($deposit === null || $deposit->status->isSettled()) {
            return $deposit;
        }

        $update = match ($payment->status) {
            PaymentStatus::RequiresCapture => ['status' => DepositStatus::Held, 'held_at' => $deposit->held_at ?? now(), 'expires_at' => $payment->capture_before],
            PaymentStatus::RequiresPaymentMethod => $payment->failure_code !== null ? ['status' => DepositStatus::Failed, 'note' => 'The card declined the hold.'] : [],
            // Cancelled without us releasing it: Stripe let the hold lapse.
            PaymentStatus::Canceled => ['status' => DepositStatus::Expired, 'released_cents' => $deposit->amount_cents - $deposit->captured_cents, 'settled_at' => now(), 'note' => 'The card hold ran out.'],
            default => [],
        };
        if ($update !== []) {
            $deposit->update($update);
        }
        // A deposit card entered at pickup: the hold on the booking card is no longer needed.
        if ($deposit->status === DepositStatus::Held && $payment->is_deposit_card && $deposit->replaces_deposit_id !== null) {
            $old = Deposit::find($deposit->replaces_deposit_id);
            if ($old !== null && $old->status === DepositStatus::Held) {
                app(SettleDeposit::class)->release($old, null, 'Replaced by a hold on another card at pickup.');
            }
        }

        return $deposit;
    }
}
