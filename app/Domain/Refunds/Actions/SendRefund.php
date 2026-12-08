<?php

namespace App\Domain\Refunds\Actions;

use App\Domain\Booking\LineKind;
use App\Domain\Payments\Gateway\PaymentGateway;
use App\Domain\Payments\Gateway\PaymentGatewayException;
use App\Domain\Payments\Gateway\RefundData;
use App\Enums\RefundReason;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** "Send refund": Stripe sends the money back to the card it came from. Safe to press twice. */
final class SendRefund
{
    public function __construct(private PaymentGateway $gateway) {}

    public function run(Refund $refund, User $staff): Refund
    {
        if (! $staff->can(StaffPermission::ManageDepositsAndRefunds->value)) {
            throw new AuthorizationException('You can not refund payments.');
        }
        if ($refund->status !== RefundStatus::Pending || $refund->stripe_refund_id !== null) {
            return $refund;
        }

        try {
            $data = $this->gateway->refund(
                (string) $refund->payment->stripe_payment_intent_id,
                $refund->amount_cents,
                "refund-{$refund->id}",
                ['reservation' => $refund->reservation->number, 'reason' => $refund->reason->value],
            );
        } catch (PaymentGatewayException $e) {
            $refund->update(['status' => RefundStatus::Failed, 'failure_message' => mb_substr($e->getMessage(), 0, 250), 'processed_at' => now()]);

            throw ValidationException::withMessages(['refund' => 'Stripe could not send the refund: '.$e->getMessage()]);
        }

        return $this->apply($refund, $data);
    }

    /** Also used by the Stripe webhook when a refund changes later (pending → succeeded or failed). */
    public function apply(Refund $refund, RefundData $data): Refund
    {
        return DB::transaction(function () use ($refund, $data) {
            $refund = Refund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            $wasCounted = $refund->status === RefundStatus::Succeeded;
            $refund->update([
                'stripe_refund_id' => $data->id, 'status' => $data->status,
                'failure_message' => $data->failureMessage, 'processed_at' => now(),
            ]);
            if ($data->status !== RefundStatus::Succeeded || $wasCounted) {
                return $refund;
            }

            $payment = $refund->payment;
            $payment->update(['refunded_cents' => $payment->refunded_cents + $refund->amount_cents]);

            $reservation = Reservation::whereKey($refund->reservation_id)->lockForUpdate()->firstOrFail();
            $refunded = $reservation->refunded_cents + $refund->amount_cents;
            $closed = in_array($reservation->status, [ReservationStatus::Cancelled, ReservationStatus::NoShow], true);
            $total = $reservation->total_cents;
            if (! $closed && in_array($refund->reason, [RefundReason::Overcharge, RefundReason::Goodwill, RefundReason::Other], true)) {
                // Money given back on a live booking lowers what the trip costs, so the balance due stays the same.
                $reservation->lines()->create([
                    'kind' => LineKind::Discount, 'description' => 'Refund · '.$refund->reason->label(), 'quantity' => 1,
                    'unit_cents' => -$refund->amount_cents, 'amount_cents' => -$refund->amount_cents, 'taxable' => false,
                    'sort' => (int) $reservation->lines()->max('sort') + 1,
                ]);
                $total -= $refund->amount_cents;
            }
            $reservation->update([
                'refunded_cents' => $refunded,
                'total_cents' => $total,
                'balance_cents' => $closed ? 0 : max(0, $total - $reservation->paid_cents + $refunded),
            ]);

            return $refund;
        });
    }
}
