<?php

namespace App\Domain\Payments;

use App\Enums\DepositStatus;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Models\Payment;
use App\Models\Refund;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * One row of "Payments & deposits" (Figma 173:8561): what the money is for, its state,
 * and the one thing staff should do next.
 */
final class PaymentRow
{
    public const DECIDE = 'decide';

    public const REFUND_DUE = 'refund_due';

    public const DECLINED = 'declined';

    public function __construct(public readonly Payment $payment) {}

    public function pendingRefundCents(): int
    {
        return (int) $this->payment->refunds->where('status', RefundStatus::Pending)->sum('amount_cents');
    }

    /** What needs doing: decide, refund_due, declined, or null. */
    public function action(): ?string
    {
        $p = $this->payment;
        if ($this->pendingRefundCents() > 0) {
            return self::REFUND_DUE;
        }
        if ($p->purpose === PaymentPurpose::DepositHold && $p->deposit?->status === DepositStatus::Held
            && in_array($p->reservation->status, [ReservationStatus::Returned, ReservationStatus::Closed, ReservationStatus::Cancelled, ReservationStatus::NoShow], true)) {
            return self::DECIDE;
        }
        if ($p->failure_code !== null && $p->status === PaymentStatus::RequiresPaymentMethod) {
            return self::DECLINED;
        }

        return null;
    }

    /** @return array{title: string, sub: string, icon: string, tone: string} */
    public function what(): array
    {
        $p = $this->payment;
        $r = $p->reservation;
        if ($this->pendingRefundCents() > 0) {
            $refund = $p->refunds->firstWhere('status', RefundStatus::Pending);
            assert($refund instanceof Refund);

            return ['title' => 'Refund', 'sub' => $refund->reason->label().' · '.$refund->created_at->format('M j'), 'icon' => 'heroicon-o-arrow-uturn-left', 'tone' => 'gold'];
        }
        if ($p->purpose === PaymentPurpose::DepositHold) {
            $d = $p->deposit;
            $sub = match (true) {
                $this->action() === self::DECIDE => $r->inspections->firstWhere(fn ($i) => $i->isReturn() && $i->newDamages()->isNotEmpty()) ? 'Damage found at return' : 'Car is back',
                $d?->status === DepositStatus::Held => $r->status === ReservationStatus::CheckedOut ? 'Held while the car is out' : 'Held before pickup',
                $d !== null => $d->status->label().($d->captured_cents > 0 ? ' · kept '.Money::format($d->captured_cents) : ''),
                default => 'Hold',
            };

            return ['title' => 'Security deposit', 'sub' => $sub, 'icon' => 'heroicon-o-lock-closed', 'tone' => 'teal'];
        }
        if ($this->action() === self::DECLINED) {
            return ['title' => $this->purposeTitle(), 'sub' => $this->purposeSub(), 'icon' => 'heroicon-o-exclamation-triangle', 'tone' => 'coral'];
        }

        return ['title' => $this->purposeTitle(), 'sub' => $this->purposeSub(), 'icon' => 'heroicon-o-currency-dollar', 'tone' => 'green'];
    }

    public function amountCents(): int
    {
        $p = $this->payment;

        return match (true) {
            $this->pendingRefundCents() > 0 => $this->pendingRefundCents(),
            $p->purpose === PaymentPurpose::DepositHold => $p->amount_cents,
            $p->captured_cents > 0 => $p->captured_cents,
            default => $p->amount_cents,
        };
    }

    /** @return array{label: string, tone: string, icon: string} */
    public function status(): array
    {
        $p = $this->payment;
        $d = $p->deposit;

        return match (true) {
            $p->voided_at !== null => ['label' => 'Voided', 'tone' => 'neutral', 'icon' => 'heroicon-o-x-circle'],
            $p->isCash() && $p->status === PaymentStatus::Succeeded => ['label' => 'Paid in cash '.($p->paid_at?->format('M j') ?? ''), 'tone' => 'success', 'icon' => 'heroicon-o-banknotes'],
            $this->action() === self::REFUND_DUE => ['label' => 'Refund due', 'tone' => 'warning', 'icon' => 'heroicon-o-clock'],
            $this->action() === self::DECIDE => ['label' => 'Decide: keep or release', 'tone' => 'warning', 'icon' => 'heroicon-o-clock'],
            $this->action() === self::DECLINED => ['label' => 'Card declined', 'tone' => 'danger', 'icon' => 'heroicon-o-exclamation-triangle'],
            $d?->status === DepositStatus::Held => ['label' => 'On hold', 'tone' => 'info', 'icon' => 'heroicon-o-information-circle'],
            $d !== null && $d->status === DepositStatus::Failed => ['label' => 'Hold declined', 'tone' => 'danger', 'icon' => 'heroicon-o-exclamation-triangle'],
            $d !== null && $d->status !== DepositStatus::Scheduled => ['label' => $d->status->label(), 'tone' => 'neutral', 'icon' => 'heroicon-o-check'],
            $p->refunded_cents > 0 && $p->refunded_cents >= $p->captured_cents => ['label' => 'Refunded', 'tone' => 'neutral', 'icon' => 'heroicon-o-arrow-uturn-left'],
            $p->refunded_cents > 0 => ['label' => 'Part refunded '.Money::format($p->refunded_cents), 'tone' => 'neutral', 'icon' => 'heroicon-o-arrow-uturn-left'],
            $p->status === PaymentStatus::Succeeded => ['label' => 'Paid '.($p->paid_at?->format('M j') ?? ''), 'tone' => 'success', 'icon' => 'heroicon-o-check-circle'],
            $p->status === PaymentStatus::Processing => ['label' => 'Processing', 'tone' => 'info', 'icon' => 'heroicon-o-clock'],
            default => ['label' => 'Waiting for payment', 'tone' => 'neutral', 'icon' => 'heroicon-o-clock'],
        };
    }

    private function purposeTitle(): string
    {
        return match ($this->payment->purpose) {
            PaymentPurpose::Booking => 'Rental paid',
            PaymentPurpose::Balance => 'Balance paid',
            PaymentPurpose::Extension => 'Extension payment',
            PaymentPurpose::AdditionalCharges => 'Return charges',
            PaymentPurpose::DepositHold => 'Security deposit',
        };
    }

    private function purposeSub(): string
    {
        $r = $this->payment->reservation;

        return match ($this->payment->purpose) {
            PaymentPurpose::Booking => trans_choice(':count day|:count days', $r->billable_days).($this->payment->amount_cents < $r->total_cents ? ' · part paid' : ''),
            default => $this->payment->receipt_number ?? '#'.$r->number,
        };
    }

    // ── Queries for the tabs ─────────────────────────────────────────

    /**
     * Leave out checkout attempts that were simply abandoned: they never took money and need nothing.
     *
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public static function listed(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereIn('payments.status', [PaymentStatus::Succeeded, PaymentStatus::RequiresCapture, PaymentStatus::Processing])
            ->orWhereNotNull('payments.failure_code')
            ->orWhereNotNull('payments.voided_at')
            ->orWhere('payments.purpose', PaymentPurpose::DepositHold));
    }

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public static function needsAction(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereHas('refunds', fn (Builder $r) => $r->where('status', RefundStatus::Pending))
            ->orWhere(fn (Builder $q) => $q->whereNotNull('payments.failure_code')->where('payments.status', PaymentStatus::RequiresPaymentMethod)
                ->where('payments.purpose', '!=', PaymentPurpose::DepositHold))
            ->orWhere(fn (Builder $q) => $q->where('payments.purpose', PaymentPurpose::DepositHold)
                ->whereHas('deposit', fn (Builder $d) => $d->where('status', DepositStatus::Held))
                ->whereHas('reservation', fn (Builder $r) => $r->whereIn('status', [ReservationStatus::Returned, ReservationStatus::Closed, ReservationStatus::Cancelled, ReservationStatus::NoShow]))));
    }

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public static function onHold(Builder $query): Builder
    {
        return $query->where('payments.purpose', PaymentPurpose::DepositHold)->whereHas('deposit', fn (Builder $d) => $d->whereIn('status', [DepositStatus::Held, DepositStatus::Renewing]));
    }

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public static function paid(Builder $query): Builder
    {
        return $query->where('payments.status', PaymentStatus::Succeeded);
    }

    /**
     * @param  Builder<Payment>  $query
     * @return Builder<Payment>
     */
    public static function withRefunds(Builder $query): Builder
    {
        return $query->whereHas('refunds');
    }
}
