<?php

namespace App\Domain\Documents;

use App\Domain\Agreements\AgreementSnapshot;
use App\Domain\Booking\LineKind;
use App\Domain\Settings\Policy;
use App\Enums\DocumentType;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\ReservationStatus;
use App\Models\Deposit;
use App\Models\Document;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\ReservationLine;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * The booking and money PDFs from Figma "Documents & PDFs" 03 and 04 (spec I7): reservation confirmation,
 * invoice & receipt, deposit hold receipt, additional charges invoice, deposit release notice and refund
 * receipt. Each is a "spec" (hero, cards, charge table, steps, notes) printed by one template, pdf/money.
 * Amounts come only from what was booked and paid; rules the owner has not approved print the purple
 * "Needs client approval" tag instead of a value.
 */
final class MoneyDocuments
{
    public const TYPES = [
        DocumentType::Confirmation, DocumentType::Receipt, DocumentType::DepositHoldReceipt,
        DocumentType::AdditionalChargesInvoice, DocumentType::DepositRelease, DocumentType::RefundReceipt,
    ];

    /** Charges added after the trip (return inspection, staff "Add charge"). */
    public const AFTER_TRIP = [LineKind::Fuel, LineKind::Mileage, LineKind::Cleaning, LineKind::Damage, LineKind::LateReturn, LineKind::Other];

    private string $tz;

    public function __construct(private DocumentStore $store, private AgreementSnapshot $snapshot, private Policy $policy)
    {
        $this->tz = (string) config('app.timezone');
    }

    /** The saved PDF for this owner, made now if it does not exist yet. */
    public function ensure(DocumentType $type, Model $owner, ?int $userId = null): Document
    {
        $existing = Document::query()->where('documentable_type', $owner->getMorphClass())->where('documentable_id', $owner->getKey())
            ->where('type', $type)->latest('version')->first();

        return $existing ?? $this->generate($type, $owner, $userId);
    }

    public function generate(DocumentType $type, Model $owner, ?int $userId = null): Document
    {
        $spec = $this->spec($type, $owner);

        return $this->store->save($owner, $type, $this->render($spec), $spec['number'], $userId);
    }

    /** @param  array<string, mixed>  $spec */
    public function render(array $spec): string
    {
        return (string) Pdf::loadView('pdf.money', ['doc' => $spec])->setPaper('letter')->output();
    }

    /** @param  array<string, mixed>  $spec */
    public function html(array $spec): string
    {
        return view('pdf.money', ['doc' => $spec])->render();
    }

    /** @return array<string, mixed> */
    public function spec(DocumentType $type, Model $owner): array
    {
        return match (true) {
            $type === DocumentType::Confirmation && $owner instanceof Reservation => $this->confirmation($owner),
            $type === DocumentType::Receipt && $owner instanceof Payment => $this->receipt($owner),
            $type === DocumentType::DepositHoldReceipt && $owner instanceof Deposit => $this->depositHold($owner),
            $type === DocumentType::AdditionalChargesInvoice && $owner instanceof Deposit => $this->additionalCharges($owner),
            $type === DocumentType::DepositRelease && $owner instanceof Deposit => $this->depositRelease($owner),
            $type === DocumentType::RefundReceipt && $owner instanceof Refund => $this->refund($owner),
            default => throw new InvalidArgumentException("No {$type->value} PDF for ".class_basename($owner)),
        };
    }

    /**
     * Every money document a booking has, for Manage My Booking and the reservation workspace.
     *
     * @return Collection<int, Document>
     */
    public function forReservation(Reservation $reservation): Collection
    {
        $owners = collect([[$reservation->getMorphClass(), [$reservation->id]],
            [(new Payment)->getMorphClass(), $reservation->payments()->pluck('id')->all()],
            [(new Deposit)->getMorphClass(), $reservation->deposits()->pluck('id')->all()],
            [(new Refund)->getMorphClass(), $reservation->refunds()->pluck('id')->all()]]);

        return Document::query()->whereIn('type', self::TYPES)
            ->where(fn ($q) => $owners->each(fn ($o) => $q->orWhere(fn ($w) => $w->where('documentable_type', $o[0])->whereIn('documentable_id', $o[1] ?: [0]))))
            ->orderBy('generated_at')->orderBy('id')->get()
            ->groupBy(fn (Document $d) => $d->type->value.$d->documentable_type.$d->documentable_id)
            ->map(fn (Collection $g) => $g->sortByDesc('version')->firstOrFail())->values();
    }

    /** @return array<string, mixed> */
    private function confirmation(Reservation $r): array
    {
        $r->loadMissing(['customer', 'vehicleClass', 'vehicle', 'lines', 'drivers', 'pickupPlace', 'returnPlace', 'payments', 'addons.addon']);
        $paid = $r->payments->filter(fn (Payment $p) => $p->purpose !== PaymentPurpose::DepositHold && $p->paid_at !== null && $p->voided_at === null);
        $b = $this->business();
        $fully = $r->balance_cents <= 0 && $r->paid_cents > 0;

        return $this->base($r->number, 'Reservation confirmation', "Reservation #{$r->number} · Booked ".$this->day($r->confirmed_at ?? $r->created_at), [
            'eyebrow' => "You're booked", 'title' => 'See you on '.$r->pickup_at->format('l').', '.($r->customer->first_name ?? 'there').'!',
            'sub' => $this->tripLine($r), 'badge' => $fully ? 'Paid in full' : ($r->paid_cents > 0 ? 'Part paid' : 'Balance due'), 'tone' => $fully ? 'green' : 'amber',
            'amount' => Money::format($r->total_cents),
        ], [
            $this->kv('Your trip', [
                ['Pickup', $this->when($r->pickup_at)], ['Return', $this->when($r->return_at)], ['Length', $r->billable_days.' '.str('day')->plural($r->billable_days)],
                ['Pickup place', $this->place($r, 'pickup')], ['Return place', $this->place($r, 'return')], ['Office phone', $b['phone']],
            ]),
            $this->kv('Vehicle, drivers & extras', [
                ['Vehicle', $r->vehicle !== null ? $r->vehicle->title() : $r->vehicleClass->name.' or similar'],
                ['Class', $r->vehicleClass->name.' · '.$r->vehicleClass->seats.' seats'],
                ['Drivers', $r->drivers->map(fn ($d) => trim($d->first_name.' '.$d->last_name).($d->getRelationValue('pivot')?->getAttribute('role') === 'primary' ? ' (main)' : ''))->implode(' · ') ?: '—'],
                ['Extras', $r->addons->map(fn ($a) => ($a->addon->name ?? 'Extra').' × '.$a->quantity)->implode(' · ') ?: 'None'],
            ], 3, 'The exact car (plate and VIN) is assigned at pickup and printed on your rental agreement.'),
            $this->charges('Price summary', $r, [
                ['Total', Money::format($r->total_cents), 'total'],
                ...$paid->map(fn (Payment $p) => ['Paid · '.($p->cardLabel() ?? 'card').' · '.$this->day($p->paid_at), '−'.Money::format($p->captured_cents), 'green'])->values()->all(),
                ...($r->refunded_cents > 0 ? [['Refunded', Money::format($r->refunded_cents), '']] : []),
                ['Balance due', Money::format($r->balance_cents), 'strong'],
            ]),
            $this->depositNote($r),
            ['type' => 'pair', 'left' => $this->list('Bring to pickup', [
                "A valid driver's license for every driver (staff check it in person)",
                'The card you booked with (for the deposit hold)',
                'Proof of your own car insurance',
            ]), 'right' => $this->kv('Manage your booking', [
                ['Online', route('manage')], ['Booking number', $r->number], ['Email on the booking', (string) $r->customer?->email],
            ], 1)],
        ]);
    }

    /** @return array<string, mixed> */
    private function receipt(Payment $p): array
    {
        $r = $p->reservation->loadMissing(['customer', 'vehicleClass', 'vehicle', 'lines', 'agreements']);
        $c = $r->customer;

        return $this->base((string) ($p->receipt_number ?? 'PAY-'.$p->id), 'Invoice & receipt', 'Invoice '.($p->receipt_number ?? '—').' · Paid '.$this->day($p->paid_at), [
            'eyebrow' => 'Payment receipt', 'title' => 'Thank you for your payment', 'sub' => "Reservation #{$r->number} · ".$this->carName($r).' · '.$this->dates($r),
            'badge' => 'Paid', 'tone' => 'green', 'amount' => Money::format($p->captured_cents),
        ], [
            ['type' => 'pair', 'left' => $this->kv('Billed to', [
                ['Name', trim(($c->first_name ?? '').' '.($c->last_name ?? ''))],
                ['Address', trim(implode(', ', array_filter([$c?->address_line1, $c?->city, trim(($c->state ?? '').' '.($c->zip ?? ''))])))],
                ['Email · phone', trim(($c->email ?? '').' · '.($c->phone ?? ''), ' ·')],
            ], 1), 'right' => $this->kv('Invoice details', [
                ['Invoice #', (string) $p->receipt_number], ['Invoice date', $this->day($p->paid_at)], ['Reservation', '#'.$r->number],
                ['Agreement', ($r->agreements->sortByDesc('version')->first()->number ?? null) ?? 'Not made yet'], ['Rental dates', $this->dates($r)],
                ['For', $p->purpose->label()],
                ['Seller tax ID', (string) $this->policy->value('business.seller_tax_id'), $this->policy->value('business.seller_tax_id') ? null : 'Needs client approval'],
            ], 2)],
            $this->charges('Charges', $r, [
                ['Total', Money::format($r->total_cents), 'total'],
                ['Amount paid', Money::format($p->captured_cents), 'green'],
                ['Balance due', Money::format($r->balance_cents), 'strong'],
            ]),
            $this->kv('Payment', $p->isCash() ? [
                ['Method', 'Paid in cash'], ['Paid on', $this->when($p->paid_at)], ['Received by', $p->receiver->name ?? 'Counter staff'],
                ...($p->note ? [['Note', $p->note]] : []), ['Receipt sent to', (string) $c?->email ?: 'Handed to the renter'],
            ] : [
                ['Method', $p->cardLabel() ?? 'Card'], ['Paid on', $this->when($p->paid_at)], ['Processed by', 'Stripe'],
                ['Payment reference', $this->mask($p->stripe_payment_intent_id)], ['Receipt sent to', (string) $c?->email],
            ], 3, stamp: 'PAID'),
            ...$this->allPayments($r),
            ['type' => 'note', 'tone' => 'muted', 'text' => 'Fuel, extra miles, tolls, tickets and cleaning are not included and are billed after return if they apply (rental agreement term 4). The security deposit is a card hold, not a charge, and is shown on its own receipt.'],
        ]);
    }

    /**
     * Paid with more than one card (or card and cash): every payment, so the last receipt is the full invoice.
     *
     * @return list<array<string, mixed>>
     */
    private function allPayments(Reservation $r): array
    {
        $paid = $r->payments()->where('purpose', '!=', PaymentPurpose::DepositHold)->whereNotNull('paid_at')->whereNull('voided_at')->orderBy('paid_at')->orderBy('id')->get();
        if ($paid->count() < 2) {
            return [];
        }

        $rows = [];
        foreach ($paid as $p) {
            $rows[] = [($p->cardLabel() ?? 'Card').' · '.$this->day($p->paid_at).' · '.$p->receipt_number, Money::format($p->captured_cents)];
        }

        return [$this->kv('Payments on this booking', $rows, 2)];
    }

    /** @return array<string, mixed> */
    private function depositHold(Deposit $d): array
    {
        $r = $d->reservation->loadMissing(['vehicle', 'vehicleClass', 'agreements']);
        $p = $d->payment;

        return $this->base('DEP-'.$this->digits($r).($d->replaces_deposit_id ? '-'.$d->id : ''), 'Security deposit receipt',
            'DEP-'.$this->digits($r).' · Hold placed '.$this->day($d->held_at), [
                'eyebrow' => 'Card hold · not a charge', 'title' => 'Your deposit hold is in place',
                'sub' => "Reservation #{$r->number}".($r->agreements->first() ? ' · Agreement '.$r->agreements->sortByDesc('version')->first()?->number : '').' · '.$this->carName($r),
                'badge' => 'On hold', 'tone' => 'teal', 'amount' => Money::format($d->amount_cents),
            ], [
                $this->kv('Hold details', [
                    ['Amount held', Money::format($d->amount_cents), $this->policy->isRuleApproved(8) ? null : 'Needs client approval'],
                    ['Card', $p?->cardLabel() ?? 'Card on file'], ['Placed', $this->when($d->held_at)],
                    ['Hold reference', $this->mask($p?->stripe_payment_intent_id)],
                    ['Expected release', $this->releaseRule(), $this->policy->isRuleApproved(11) ? null : 'Needs client approval'],
                    ['Hold ends by', $d->expires_at ? $this->day($d->expires_at) : '—'],
                ]),
                $this->steps('What happens next', [
                    ['Hold placed', 'Your bank shows it as pending.', true],
                    ['Car returned', $this->when($r->return_at).'. We inspect it with you.', $r->checked_in_at !== null],
                    ['Final check', 'Fuel, miles, tolls and cleaning are checked against the agreement.', false],
                    ['Released', 'What is not used is released. Banks take 5–10 business days to drop the pending line.', false],
                ]),
                $this->list('What the deposit can cover', [
                    'Refuel if the car comes back with less fuel than at pickup',
                    'Extra miles above the allowance on your agreement',
                    'Cleaning (heavy sand, pet hair, smoking)',
                    'Tolls, parking tickets and fines received during the rental',
                    'Damage found at the return inspection (photos shown to you first)',
                ], 'Any amount we keep comes with an itemized invoice and inspection photos.'),
            ]);
    }

    /** @return array<string, mixed> */
    private function additionalCharges(Deposit $d): array
    {
        $r = $d->reservation->loadMissing(['customer', 'vehicle', 'vehicleClass', 'lines', 'agreements', 'inspections.performer']);
        $p = $d->payment;
        $after = $r->lines->filter(fn ($l) => in_array($l->kind, self::AFTER_TRIP, true));
        $total = (int) $after->sum('amount_cents');
        $return = $r->inspections->first(fn ($i) => $i->isReturn());
        $invoice = (string) ($p->receipt_number ?? 'INV-'.$this->digits($r).'-A');

        return $this->base($invoice, 'Additional charges', "Invoice {$invoice} · ".$this->day($d->settled_at), [
            'eyebrow' => 'After your return', 'title' => 'Charges after your trip',
            'sub' => "Reservation #{$r->number} · ".$this->carName($r).($r->checked_in_at ? ' · returned '.$this->when($r->checked_in_at) : ''),
            'badge' => 'Paid from deposit', 'tone' => 'teal', 'amount' => Money::format($d->captured_cents),
        ], [
            ['type' => 'pair', 'left' => $this->kv('Billed to', [
                ['Name', trim(($r->customer->first_name ?? '').' '.($r->customer->last_name ?? ''))], ['Email', (string) $r->customer?->email],
            ], 1), 'right' => $this->kv('Reference', [
                ['Invoice #', $invoice], ['Agreement', ($r->agreements->sortByDesc('version')->first()->number ?? null) ?? '—'],
                ['Return inspection', $r->number.'-IN'], ['Closed by', $return->performer->name ?? '—'],
            ], 2)],
            ['type' => 'lines', 'title' => 'Charges', 'rows' => $after->map(fn ($l) => $this->lineRow($l))->values()->all(), 'totals' => [
                ['Total additional charges', Money::format($total), 'total'],
                ['Paid from security deposit hold · '.($p?->cardLabel() ?? 'card'), '−'.Money::format($d->captured_cents), 'green'],
                ['Balance due', Money::format($r->balance_cents), 'strong'],
            ]],
            ['type' => 'note', 'tone' => 'teal', 'text' => 'Questions about a charge? Reply to the email or call '.$this->business()['phone'].'. Inspection photos are available on request.'],
        ]);
    }

    /** @return array<string, mixed> */
    private function depositRelease(Deposit $d): array
    {
        $r = $d->reservation->loadMissing(['customer', 'vehicle', 'vehicleClass', 'agreements', 'inspections']);
        $p = $d->payment;
        $return = $r->inspections->first(fn ($i) => $i->isReturn());
        $released = $d->released_cents ?: max(0, $d->amount_cents - $d->captured_cents);
        $rows = [['Deposit hold placed', null, $this->short($d->held_at), Money::format($d->amount_cents), null, '']];
        if ($d->captured_cents > 0) {
            $rows[] = ['Kept for additional charges', $d->note, $p?->receipt_number, '−'.Money::format($d->captured_cents), null, 'amber'];
        }
        $rows[] = ['Released back to your card', null, $this->short($d->settled_at), Money::format($released), null, 'green'];

        return $this->base('DEP-'.$this->digits($r).'-R'.($d->replaces_deposit_id ? '-'.$d->id : ''), 'Deposit release notice',
            'DEP-'.$this->digits($r).' · '.$this->day($d->settled_at), [
                'eyebrow' => 'Security deposit', 'title' => 'We released your deposit',
                'sub' => "Reservation #{$r->number} · ".($p?->cardLabel() ?? 'card').' · hold placed '.$this->short($d->held_at),
                'badge' => 'Released', 'tone' => 'green', 'amount' => Money::format($released),
            ], [
                ['type' => 'lines', 'title' => 'How your '.Money::format($d->amount_cents).' hold was used', 'rows' => $rows, 'totals' => [],
                    'bar' => ['kept' => $d->captured_cents, 'released' => $released]],
                $this->steps('When will I see it?', [
                    ['Car returned', $r->checked_in_at ? $this->when($r->checked_in_at) : 'Not yet', $r->checked_in_at !== null],
                    ['Inspection closed', $return?->completed_at ? $this->when($return->completed_at) : '—', $return?->completed_at !== null],
                    ['Released', $this->when($d->settled_at), true],
                    ['On your statement', 'Usually 5–10 business days, depending on your bank.', false],
                ]),
                $this->kv('Reference', [
                    ['Card', $p?->cardLabel() ?? 'Card on file'], ['Stripe reference', $this->mask($p?->stripe_payment_intent_id)],
                    ['Agreement', ($r->agreements->sortByDesc('version')->first()->number ?? null) ?? '—'],
                ], 3, ($d->captured_cents > 0 ? 'Only the '.Money::format($d->captured_cents).' was actually charged. ' : '')
                    .'The released amount was never taken from your account; it was a pending hold that now disappears.'),
                ['type' => 'banner', 'text' => 'Thanks for riding the coast with us, '.($r->customer->first_name ?? 'friend').'.', 'sub' => 'Book your next trip at '.preg_replace('#^https?://#', '', (string) config('app.url'))],
            ]);
    }

    /** @return array<string, mixed> */
    private function refund(Refund $f): array
    {
        $r = $f->reservation->loadMissing(['customer', 'vehicleClass', 'vehicle']);
        $p = $f->payment;
        $n = $r->refunds()->where('id', '<=', $f->id)->count();
        $number = 'RF-'.$this->digits($r).($n > 1 ? '-'.$n : '');
        $cancelled = in_array($r->status, [ReservationStatus::Cancelled, ReservationStatus::NoShow], true);
        $kept = max(0, $p->captured_cents - $p->refunded_cents);
        $rule = $cancelled && ! $this->policy->isRuleApproved(23);

        $rows = [['Original payment · '.$this->short($p->paid_at), $p->receipt_number, null, Money::format($p->captured_cents), null, '']];
        if ($kept > 0 && $f->status === RefundStatus::Succeeded) {
            $rows[] = [$cancelled ? 'Kept under the cancellation rule' : 'Not refunded', null, null, Money::format($kept), $rule ? 'Needs client approval' : null, ''];
        }
        $rows[] = ['Refund total · '.$f->reason->label(), $f->note, null, Money::format($f->amount_cents), null, 'green'];

        return $this->base($number, 'Refund receipt', "Refund {$number} · ".$this->day($f->processed_at ?? $f->created_at), [
            'eyebrow' => $cancelled ? 'Booking cancelled' : 'Refund', 'title' => 'Your refund is on its way',
            'sub' => "Reservation #{$r->number} · ".$this->carName($r).' · '.$this->dates($r),
            'badge' => $f->status === RefundStatus::Succeeded ? 'Refunded' : 'Sending', 'tone' => 'green', 'amount' => Money::format($f->amount_cents),
        ], [
            ['type' => 'pair', 'left' => $this->kv('Refunded to', [
                ['Name', trim(($r->customer->first_name ?? '').' '.($r->customer->last_name ?? ''))], ['Email', (string) $r->customer?->email], ['Card', $p->cardLabel() ?? 'Card on file'],
            ], 1), 'right' => $this->kv('Reference', [
                ['Refund #', $number], ['Original invoice', (string) ($p->receipt_number ?? '—')],
                ['Stripe refund ref', $this->mask($f->stripe_refund_id)], ['Pickup was', $this->when($r->pickup_at)],
                ...($cancelled && $r->cancelled_at ? [['Cancelled', $this->when($r->cancelled_at)]] : []),
            ], 2)],
            ['type' => 'lines', 'title' => 'Refund details', 'rows' => $rows, 'totals' => []],
            $this->steps('When will I see it?', [
                [$cancelled ? 'Cancelled' : 'Requested', $this->when($cancelled ? ($r->cancelled_at ?? $f->created_at) : $f->created_at), true],
                ['Refund sent', $f->processed_at ? $this->when($f->processed_at).' via Stripe' : 'Sending', $f->status === RefundStatus::Succeeded],
                ['On your statement', 'Usually 5–10 business days, depending on your bank.', false],
            ]),
            ...($cancelled ? [['type' => 'note', 'tone' => 'muted', 'title' => 'Cancellation rule used',
                'text' => $rule ? 'The cancellation rule is being finalised; our team confirmed this refund.' : (string) $this->policy->value('booking.cancellation_wording'),
                'tag' => $rule ? 'Needs client approval' : null]] : []),
        ]);
    }

    // ---- building blocks --------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $hero
     * @param  list<array<string, mixed>|null>  $sections
     * @return array<string, mixed>
     */
    private function base(string $number, string $title, string $meta, array $hero, array $sections): array
    {
        return ['number' => $number, 'title' => $title, 'meta' => $meta, 'hero' => $hero, 'business' => $this->business(),
            'sections' => array_values(array_filter($sections))];
    }

    /**
     * @param  list<array{0: string, 1: string|null, 2?: string|null}>  $items
     * @return array<string, mixed>
     */
    private function kv(string $title, array $items, int $cols = 3, ?string $note = null, ?string $stamp = null): array
    {
        return ['type' => 'kv', 'title' => $title, 'cols' => $cols, 'note' => $note, 'stamp' => $stamp,
            'items' => array_map(fn ($i) => ['label' => $i[0], 'value' => ($i[1] ?? '') === '' ? '—' : $i[1], 'tag' => $i[2] ?? null], $items)];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $totals
     * @return array<string, mixed>
     */
    private function charges(string $title, Reservation $r, array $totals): array
    {
        return ['type' => 'lines', 'title' => $title, 'rows' => $r->lines->sortBy('sort')->map(fn ($l) => $this->lineRow($l))->values()->all(), 'totals' => $totals];
    }

    /** @return array{0: string, 1: string|null, 2: string|null, 3: string, 4: string|null, 5: string} */
    private function lineRow(ReservationLine $l): array
    {
        $qty = $l->quantity > 1 && $l->unit_cents !== null ? rtrim(rtrim(number_format($l->quantity, 2), '0'), '.').' × '.number_format($l->unit_cents / 100, 2) : null;

        return [$l->description, null, $qty, Money::format($l->amount_cents), null, $l->amount_cents < 0 ? 'green' : ''];
    }

    /**
     * @param  list<array{0: string, 1: string, 2: bool}>  $steps
     * @return array<string, mixed>
     */
    private function steps(string $title, array $steps): array
    {
        return ['type' => 'steps', 'title' => $title, 'steps' => array_map(fn ($s) => ['label' => $s[0], 'sub' => $s[1], 'done' => $s[2]], $steps)];
    }

    /**
     * @param  list<string>  $items
     * @return array<string, mixed>
     */
    private function list(string $title, array $items, ?string $note = null): array
    {
        return ['type' => 'list', 'title' => $title, 'items' => $items, 'note' => $note];
    }

    /** @return array<string, mixed> */
    private function depositNote(Reservation $r): array
    {
        if (! $this->policy->isRuleApproved(8)) {
            return ['type' => 'note', 'tone' => 'amber', 'text' => 'A refundable security deposit hold is placed on the same card. It is not a charge.', 'tag' => 'Needs client approval'];
        }

        return ['type' => 'note', 'tone' => 'amber', 'text' => $r->deposit_cents > 0
            ? 'We place a refundable '.Money::format($r->deposit_cents).' security deposit hold on the same card. It is not a charge.'
            : 'No security deposit is held for this booking.'];
    }

    private function releaseRule(): string
    {
        $hours = $this->policy->value('money.deposit_release_hours');

        return is_numeric($hours) ? 'Within '.(int) $hours.' hours after a clean, paid return' : 'After return';
    }

    /** @return array{name: string, legal_name: string, address: string, phone: string, email: string} */
    private function business(): array
    {
        $b = $this->snapshot->business();

        return ['name' => (string) $b['name'], 'legal_name' => (string) $b['legal_name'], 'address' => (string) $b['address'], 'phone' => (string) $b['phone'], 'email' => (string) $b['email']];
    }

    private function place(Reservation $r, string $which): string
    {
        $address = $which === 'pickup' ? $r->pickup_address : $r->return_address;
        if (is_array($address) && ($address['line1'] ?? null)) {
            return 'Delivery: '.$address['line1'];
        }
        $place = $which === 'pickup' ? $r->pickupPlace : ($r->returnPlace ?? $r->pickupPlace);

        return $place !== null ? $place->name : 'Our office';
    }

    private function tripLine(Reservation $r): string
    {
        return $this->carName($r).' · '.$r->pickup_at->format('D, M j').' → '.$r->return_at->format('D, M j, Y').' · '.$r->billable_days.' '.str('day')->plural($r->billable_days);
    }

    private function carName(Reservation $r): string
    {
        return $r->vehicle !== null ? $r->vehicle->title().' · '.$r->vehicle->unit_number : $r->vehicleClass->name;
    }

    private function dates(Reservation $r): string
    {
        return $r->pickup_at->format('M j').' – '.$r->return_at->format($r->pickup_at->month === $r->return_at->month ? 'j, Y' : 'M j, Y');
    }

    private function digits(Reservation $r): string
    {
        return (string) preg_replace('/\D+/', '', $r->number);
    }

    private function mask(?string $id): string
    {
        return $id === null ? '—' : (str_contains($id, '_') ? strstr($id, '_', true).'_••••••'.substr($id, -4) : '••••'.substr($id, -4));
    }

    private function when(?CarbonInterface $at): string
    {
        return $at === null ? '—' : $at->copy()->tz($this->tz)->format('D, M j, Y · g:i A');
    }

    private function day(?CarbonInterface $at): string
    {
        return $at === null ? '—' : $at->copy()->tz($this->tz)->format('D, M j, Y');
    }

    private function short(?CarbonInterface $at): ?string
    {
        return $at?->copy()->tz($this->tz)->format('M j');
    }

    /** True when a payment is a money-in that gets its own receipt (not a deposit hold). */
    public static function hasReceipt(Payment $p): bool
    {
        return $p->purpose !== PaymentPurpose::DepositHold && $p->paid_at !== null && $p->status === PaymentStatus::Succeeded;
    }
}
