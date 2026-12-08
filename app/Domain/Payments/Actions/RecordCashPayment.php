<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Payments\CashPayments;
use App\Enums\DocumentType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\ReservationStatus;
use App\Enums\StaffPermission;
use App\Mail\BookingConfirmed;
use App\Mail\PaymentReceipt;
use App\Models\NumberSequence;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cash taken at the counter (rule 12, only when the owner turned it on). Saved as a payment with
 * method cash so the balance, receipts and reports include it; the receipt PDF says "Paid in cash"
 * and is emailed when the renter has an email address.
 */
final class RecordCashPayment
{
    /** Where cash can be taken (a booking waiting for payment is confirmed by the full total). */
    public const STATUSES = [ReservationStatus::PendingPayment, ReservationStatus::Confirmed, ReservationStatus::CheckedOut, ReservationStatus::Returned];

    public function __construct(private CashPayments $cash) {}

    public function run(Reservation $reservation, User $staff, int $cents, ?string $note = null): Payment
    {
        if (! $staff->can(StaffPermission::TakePayments->value)) {
            throw new AuthorizationException('You can not take payments.');
        }
        if (! $this->cash->enabled()) {
            throw ValidationException::withMessages(['amount' => 'Cash payments are turned off. The owner can turn them on in Settings › Business rules › Payment options.']);
        }

        $confirmed = false;
        $payment = DB::transaction(function () use ($reservation, $staff, $cents, $note, &$confirmed) {
            $r = Reservation::whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if (! in_array($r->status, self::STATUSES, true)) {
                throw ValidationException::withMessages(['amount' => 'Cash can only be taken on a booking waiting for payment, a confirmed booking, a car that is out, or one just returned.']);
            }
            // Full payment only: an unpaid booking is confirmed by the whole total, never part of it.
            if ($r->status === ReservationStatus::PendingPayment && $cents !== $r->balance_cents) {
                throw ValidationException::withMessages(['amount' => 'This booking is not confirmed yet: take the full total of '.Money::format($r->balance_cents).'.']);
            }
            if ($cents < 100) {
                throw ValidationException::withMessages(['amount' => 'Enter at least $1.00.']);
            }
            if ($cents > $r->balance_cents) {
                throw ValidationException::withMessages(['amount' => 'Enter at most '.Money::format($r->balance_cents).' (the balance due).']);
            }

            $payment = Payment::create([
                'reservation_id' => $r->id, 'customer_id' => $r->customer_id, 'purpose' => PaymentPurpose::Balance,
                'method' => PaymentMethod::Cash, 'received_by' => $staff->id, 'created_by' => $staff->id,
                'note' => ($note = trim((string) $note)) === '' ? null : mb_substr($note, 0, 500),
                'amount_cents' => $cents, 'captured_cents' => $cents, 'status' => PaymentStatus::Succeeded, 'paid_at' => now(),
                'receipt_number' => sprintf('INV-%d-%04d', now()->year, NumberSequence::take('invoice', now()->year, 1)),
                'idempotency_key' => "res:{$r->id}:cash:".Str::uuid(),
            ]);
            CashPayments::rebalance($r, $r->paid_cents + $cents);
            if ($r->status === ReservationStatus::PendingPayment) {
                app(ConfirmPaidBooking::class)->run($r);
                $confirmed = true;
            }

            activity()->performedOn($r)->causedBy($staff)
                ->withProperties(['payment' => $payment->id, 'cents' => $cents, 'receipt' => $payment->receipt_number])
                ->log('Cash payment recorded');

            return $payment;
        });

        app(MoneyDocuments::class)->ensure(DocumentType::Receipt, $payment, $staff->id);
        if ($reservation->customer?->email) {
            // Like a card payment: the first payment confirms the booking (confirmation includes the invoice).
            Mail::to($reservation->customer->email)->queue($confirmed ? new BookingConfirmed($reservation->id, $payment->id) : new PaymentReceipt($payment->id));
        }

        return $payment->refresh();
    }
}
