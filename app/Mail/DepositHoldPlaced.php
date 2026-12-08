<?php

namespace App\Mail;

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Settings\Policy;
use App\Enums\DocumentType;
use App\Models\Deposit;
use App\Support\Money;

/** Spec I7 "Deposit hold placed": the card hold, what it can cover and when it goes, with the hold receipt PDF. */
class DepositHoldPlaced extends CustomerEmail
{
    public function __construct(public int $depositId) {}

    protected function details(): array
    {
        $d = Deposit::with(['reservation.customer', 'payment'])->findOrFail($this->depositId);
        $r = $d->reservation;
        $policy = app(Policy::class);

        return [
            'subject' => 'Deposit hold: '.Money::format($d->amount_cents).' on your card · #'.$r->number,
            'preheader' => 'A hold, not a charge. It is released after your return.',
            'number' => $r->number, 'eyebrow' => 'Card hold · not a charge', 'title' => 'Your deposit hold is in place',
            'intro' => 'We placed a refundable security deposit hold on your card. Your bank shows it as pending; it is not a charge.',
            'rows' => [
                ['Amount held', Money::format($d->amount_cents), $policy->isRuleApproved(8) ? null : 'Needs client approval'],
                ['Card', $d->payment?->cardLabel() ?? 'Card on file'],
                ['Return', $r->return_at->format('D, M j · g:i A')],
                ['Released', 'After your return and the final check', $policy->isRuleApproved(11) ? null : 'Needs client approval'],
            ],
            'note' => 'Anything we keep comes with an itemized invoice and inspection photos. The rest is released to your card.',
            'documents' => [app(MoneyDocuments::class)->ensure(DocumentType::DepositHoldReceipt, $d)],
        ];
    }
}
