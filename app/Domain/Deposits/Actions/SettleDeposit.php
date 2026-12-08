<?php

namespace App\Domain\Deposits\Actions;

use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Enums\DepositStatus;
use App\Enums\PaymentStatus;
use App\Enums\StaffPermission;
use App\Models\Deposit;
use App\Models\NumberSequence;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Decide: keep or release" (Figma Payments & deposits). Keeping takes part or all of the hold
 * to pay what the renter owes on the bill; Stripe gives the rest back. Releasing gives it all back.
 */
final class SettleDeposit
{
    public function __construct(private PaymentGateway $gateway) {}

    /** Keep up to the balance due. Returns the cents kept. */
    public function keep(Deposit $deposit, int $cents, User $staff, ?string $note = null): int
    {
        $this->authorize($staff);
        $this->assertOpen($deposit);
        $reservation = $deposit->reservation;
        $limit = min($deposit->capturableCents(), $reservation->balance_cents);
        if ($reservation->balance_cents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Nothing is owed on this booking. Add the return charges to the bill first, or release the deposit.']);
        }
        if ($cents <= 0 || $cents > $limit) {
            throw ValidationException::withMessages(['amount' => 'Keep between $0.01 and '.Money::format($limit).' (what is owed, up to the hold).']);
        }
        $payment = $deposit->payment ?? throw ValidationException::withMessages(['amount' => 'This deposit has no card hold.']);

        try {
            $intent = $this->gateway->captureIntent((string) $payment->stripe_payment_intent_id, $cents, "deposit-capture-{$deposit->id}");
        } catch (PaymentGatewayException $e) {
            throw ValidationException::withMessages(['amount' => 'Stripe could not take the deposit: '.$e->getMessage()]);
        }

        DB::transaction(function () use ($deposit, $payment, $cents, $staff, $note, $intent) {
            $payment->update([
                'status' => $intent->status, 'captured_cents' => $cents, 'paid_at' => now(),
                'stripe_charge_id' => $intent->chargeId ?? $payment->stripe_charge_id,
                'receipt_number' => sprintf('INV-%d-%04d', now()->year, NumberSequence::take('invoice', now()->year, 1)),
            ]);
            $full = $cents >= $deposit->amount_cents;
            $deposit->update([
                'status' => $full ? DepositStatus::Captured : DepositStatus::PartiallyCaptured,
                'captured_cents' => $cents, 'released_cents' => $deposit->amount_cents - $cents,
                'settled_at' => now(), 'settled_by' => $staff->id, 'note' => $note,
            ]);
            $reservation = Reservation::whereKey($deposit->reservation_id)->lockForUpdate()->firstOrFail();
            $reservation->update([
                'paid_cents' => $reservation->paid_cents + $cents,
                'balance_cents' => max(0, $reservation->balance_cents - $cents),
            ]);
        });

        return $cents;
    }

    public function release(Deposit $deposit, ?User $staff, ?string $note = null): Deposit
    {
        if ($staff !== null) {
            $this->authorize($staff);
        }
        if ($deposit->status === DepositStatus::Scheduled || $deposit->status === DepositStatus::Failed) {
            $deposit->update(['status' => DepositStatus::Released, 'settled_at' => now(), 'settled_by' => $staff?->id, 'note' => $note ?? 'Not needed.']);

            return $deposit;
        }
        $this->assertOpen($deposit);
        $payment = $deposit->payment;
        if ($payment?->stripe_payment_intent_id !== null) {
            try {
                $intent = $this->gateway->cancelIntent($payment->stripe_payment_intent_id);
                $payment->update(['status' => $intent->status]);
            } catch (PaymentGatewayException $e) {
                throw ValidationException::withMessages(['deposit' => 'Stripe could not release the hold: '.$e->getMessage()]);
            }
        }
        $deposit->update([
            'status' => DepositStatus::Released, 'released_cents' => $deposit->amount_cents - $deposit->captured_cents,
            'settled_at' => now(), 'settled_by' => $staff?->id, 'note' => $note,
        ]);

        return $deposit;
    }

    private function assertOpen(Deposit $deposit): void
    {
        if (! $deposit->status->isOnCard()) {
            throw ValidationException::withMessages(['deposit' => 'This deposit is not on hold any more ('.strtolower($deposit->status->label()).').']);
        }
        if ($deposit->payment?->status !== PaymentStatus::RequiresCapture) {
            throw ValidationException::withMessages(['deposit' => 'The card hold is not ready yet.']);
        }
    }

    private function authorize(User $staff): void
    {
        if (! $staff->can(StaffPermission::ManageDepositsAndRefunds->value)) {
            throw new AuthorizationException('You can not keep or release deposits.');
        }
    }
}
