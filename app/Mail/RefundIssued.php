<?php

namespace App\Mail;

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Settings\Policy;
use App\Enums\DocumentType;
use App\Enums\ReservationStatus;
use App\Models\Refund;
use App\Support\Money;

/** Figma Email 4 "Refund issued", with the refund receipt PDF. */
class RefundIssued extends CustomerEmail
{
    public function __construct(public int $refundId) {}

    protected function details(): array
    {
        $f = Refund::with(['reservation.customer', 'payment'])->findOrFail($this->refundId);
        $r = $f->reservation;
        $cancelled = in_array($r->status, [ReservationStatus::Cancelled, ReservationStatus::NoShow], true);

        return [
            'subject' => 'Refund issued: '.Money::format($f->amount_cents).' · #'.$r->number,
            'preheader' => $cancelled ? 'Your booking is cancelled and the refund is on its way back to your card.' : 'Your refund is on its way back to your card.',
            'number' => $r->number, 'eyebrow' => 'Refund issued', 'title' => 'Your refund is on its way, '.($r->customer->first_name ?? 'friend'),
            'intro' => $cancelled ? "We cancelled reservation #{$r->number} as you asked. Sorry we won't see you this time." : "We sent a refund for reservation #{$r->number}.",
            'rows' => [
                ['Refund', Money::format($f->amount_cents), null, 'green'],
                ['To', $f->payment->cardLabel() ?? 'Your card'],
                ['Reason', $f->reason->label()],
                ...($cancelled && ! app(Policy::class)->isRuleApproved(23) ? [['Cancellation rule', 'Confirmed by our team', 'Needs client approval']] : []),
                ['Refund reference', $f->stripe_refund_id ? substr($f->stripe_refund_id, 0, 3).'••••••'.substr($f->stripe_refund_id, -4) : '—'],
                ['Expected on statement', '5–10 business days'],
            ],
            'button' => ['Book another trip', route('home')],
            'documents' => [app(MoneyDocuments::class)->ensure(DocumentType::RefundReceipt, $f)],
        ];
    }
}
