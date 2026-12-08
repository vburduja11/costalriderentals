<?php

namespace App\Mail;

use App\Domain\Documents\MoneyDocuments;
use App\Domain\Manage\BookingAccess;
use App\Enums\DocumentType;
use App\Models\Deposit;
use App\Support\Money;

/** Figma Email 3 "Trip complete & deposit released": what was kept and released, with the release notice, charges invoice, agreement and return inspection. */
class TripComplete extends CustomerEmail
{
    public function __construct(public int $depositId) {}

    protected function details(): array
    {
        $d = Deposit::with(['reservation.customer', 'reservation.lines', 'reservation.agreements.document', 'reservation.inspections.document', 'payment'])->findOrFail($this->depositId);
        $r = $d->reservation;
        $docs = app(MoneyDocuments::class);
        $released = $d->released_cents ?: max(0, $d->amount_cents - $d->captured_cents);
        $rows = [['Deposit hold', Money::format($d->amount_cents)]];
        foreach ($r->lines->filter(fn ($l) => in_array($l->kind, MoneyDocuments::AFTER_TRIP, true)) as $line) {
            $rows[] = [$line->description, '−'.Money::format($line->amount_cents)];
        }
        if ($d->captured_cents > 0) {
            $rows[] = ['Kept in total', '−'.Money::format($d->captured_cents)];
        }
        $rows[] = ['Released to your card', Money::format($released), null, 'green'];

        return [
            'subject' => $d->captured_cents > 0
                ? 'Trip complete: '.Money::format($released).' of your deposit released'
                : 'Trip complete: your '.Money::format($d->amount_cents).' deposit hold is released',
            'preheader' => $d->captured_cents > 0 ? 'We kept '.Money::format($d->captured_cents).'. Itemized invoice attached.' : 'Nothing was kept. Thanks for riding with us.',
            'number' => $r->number, 'eyebrow' => 'Trip complete', 'title' => 'Thanks for riding the coast, '.($r->customer->first_name ?? 'friend'),
            'intro' => 'The car is checked in. Here is what happened with your '.Money::format($d->amount_cents).' deposit hold.',
            'rows' => $rows,
            'note' => 'Released money is a hold that disappears, not a new payment. Your bank usually removes it in 5–10 business days.',
            'button' => ['See your booking', app(BookingAccess::class)->link($r)], 'aside' => 'Questions? Just reply.',
            'documents' => [
                $r->agreements->sortByDesc('version')->first()?->document,
                $r->inspections->first(fn ($i) => $i->isReturn())?->document,
                $d->captured_cents > 0 ? $docs->ensure(DocumentType::AdditionalChargesInvoice, $d) : null,
                $docs->ensure(DocumentType::DepositRelease, $d),
            ],
        ];
    }
}
