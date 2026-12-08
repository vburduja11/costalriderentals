<?php

namespace App\Domain\Payments\Actions;

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Payments\CashPayments;
use App\Enums\DocumentType;
use App\Enums\StaffRole;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Owner only: correct the amount or note of a cash payment. The change is logged and the receipt reissued. */
final class EditCashPayment
{
    public function run(Payment $payment, User $owner, int $cents, ?string $note): Payment
    {
        if (! $owner->hasRole(StaffRole::Owner->value)) {
            throw new AuthorizationException('Only the owner can change a cash payment.');
        }

        DB::transaction(function () use ($payment, $owner, $cents, $note) {
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! $p->isCash() || $p->voided_at !== null) {
                throw ValidationException::withMessages(['amount' => 'Only a cash payment that is not voided can be changed.']);
            }
            $r = Reservation::whereKey($p->reservation_id)->lockForUpdate()->firstOrFail();
            $max = $r->balance_cents + $p->captured_cents;
            if ($cents < 100 || $cents > $max) {
                throw ValidationException::withMessages(['amount' => 'Enter between $1.00 and '.Money::format($max).'.']);
            }
            $from = $p->captured_cents;
            $p->update(['amount_cents' => $cents, 'captured_cents' => $cents, 'note' => ($note = trim((string) $note)) === '' ? $p->note : mb_substr($note, 0, 500)]);
            CashPayments::rebalance($r, $r->paid_cents - $from + $cents);

            activity()->performedOn($r)->causedBy($owner)
                ->withProperties(['payment' => $p->id, 'from_cents' => $from, 'to_cents' => $cents, 'note' => $p->note])
                ->log('Cash payment edited');
        });

        app(MoneyDocuments::class)->generate(DocumentType::Receipt, $payment->refresh(), $owner->id);

        return $payment;
    }
}
