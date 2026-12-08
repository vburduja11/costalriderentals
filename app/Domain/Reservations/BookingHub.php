<?php

namespace App\Domain\Reservations;

use App\Enums\DocumentType;
use App\Enums\PaymentPurpose;
use App\Http\Controllers\Admin\DocumentForController;
use App\Models\Agreement;
use App\Models\BookingChange;
use App\Models\DeliveryJob;
use App\Models\Deposit;
use App\Models\Document;
use App\Models\EmailLog;
use App\Models\Inspection;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Money;
use App\Support\StripeDashboard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/**
 * What the booking workspace lists under Payments, Inspections, Documents, Emails and Activity
 * (spec I4 "Reservation workspace"): every record of the rental, with who, when and the link to
 * the page or PDF behind it.
 */
final class BookingHub
{
    private string $tz;

    public function __construct(private Reservation $r)
    {
        $this->tz = (string) config('app.timezone');
    }

    public static function for(Reservation $r): self
    {
        return new self($r->loadMissing(['payments.receiver', 'payments.refunds.requester', 'deposits.payment', 'inspections.performer', 'inspections.photos', 'inspections.damages', 'inspections.document']));
    }

    /**
     * Charges, cash, refunds and deposit holds, newest first.
     *
     * @return list<array{kind: string, title: string, sub: string, amount: string, status: string, tone: string, receipt: ?string, stripe: ?string}>
     */
    public function money(): array
    {
        $takers = $this->creators((new Payment)->getMorphClass(), $this->r->payments->map(fn (Payment $p) => $p->id)->values()->all());
        $rows = [];
        foreach ($this->r->payments as $p) {
            if ($p->purpose === PaymentPurpose::DepositHold) {
                continue; // shown with its deposit below
            }
            $method = $p->isCash() ? 'Cash' : ($p->cardLabel() ?? 'Card');
            $who = $p->isCash() ? ($p->receiver->name ?? 'Staff') : ($takers[$p->id] ?? 'Online, by the renter');
            $rows[] = [
                'kind' => 'payment', 'at' => $p->paid_at ?? $p->created_at,
                'title' => $method.' · '.$p->purpose->label(),
                'sub' => $this->when($p->paid_at ?? $p->created_at).' · '.$who.($p->receipt_number ? ' · '.$p->receipt_number : '').($p->note ? ' · '.$p->note : '')
                    .($p->voided_at ? ' · voided: '.$p->void_reason : ''),
                'amount' => Money::format($p->captured_cents ?: $p->amount_cents),
                'status' => $p->voided_at ? 'Voided' : $p->status->label(), 'tone' => $p->voided_at ? 'neutral' : $this->tone($p->status->value),
                'receipt' => $p->paid_at && ! $p->voided_at ? DocumentForController::url(DocumentType::Receipt, $p) : null,
                'stripe' => $p->isCash() ? null : StripeDashboard::payment($p->stripe_payment_intent_id),
            ];
            foreach ($p->refunds as $f) {
                $rows[] = [
                    'kind' => 'refund', 'at' => $f->processed_at ?? $f->created_at,
                    'title' => 'Refund to '.($p->isCash() ? 'cash' : ($p->cardLabel() ?? 'card')).' · '.$f->reason->label(),
                    'sub' => $this->when($f->processed_at ?? $f->created_at).' · '.($f->requester->name ?? 'System').($f->note ? ' · '.$f->note : ''),
                    'amount' => '−'.Money::format($f->amount_cents), 'status' => $f->status->label(), 'tone' => $this->tone($f->status->value),
                    'receipt' => $f->processed_at ? DocumentForController::url(DocumentType::RefundReceipt, $f) : null,
                    'stripe' => StripeDashboard::refund($f->stripe_refund_id) ?? StripeDashboard::payment($p->stripe_payment_intent_id),
                ];
            }
        }
        foreach ($this->r->deposits as $d) {
            $rows[] = [
                'kind' => 'deposit', 'at' => $d->held_at ?? $d->place_at ?? $d->created_at,
                'title' => 'Security deposit hold'.($d->payment?->cardLabel() ? ' · '.$d->payment->cardLabel() : ''),
                'sub' => ($d->held_at ? 'Held '.$this->when($d->held_at) : ($d->place_at ? 'Placed '.$this->when($d->place_at) : 'Not placed yet'))
                    .($d->expires_at ? ' · ends '.$this->when($d->expires_at) : '')
                    .($d->captured_cents > 0 ? ' · kept '.Money::format($d->captured_cents) : '').($d->released_cents > 0 ? ' · released '.Money::format($d->released_cents) : ''),
                'amount' => Money::format($d->amount_cents), 'status' => $d->status->label(), 'tone' => 'info',
                'receipt' => $d->held_at ? DocumentForController::url($d->settled_at ? DocumentType::DepositRelease : DocumentType::DepositHoldReceipt, $d) : null,
                'stripe' => StripeDashboard::payment($d->payment?->stripe_payment_intent_id),
            ];
        }

        usort($rows, fn (array $a, array $b) => ($b['at']?->getTimestamp() ?? 0) <=> ($a['at']?->getTimestamp() ?? 0));

        return array_map(fn (array $row) => ['kind' => $row['kind'], 'title' => $row['title'], 'sub' => $row['sub'], 'amount' => $row['amount'],
            'status' => $row['status'], 'tone' => $row['tone'], 'receipt' => $row['receipt'], 'stripe' => $row['stripe']], $rows);
    }

    /** @return Collection<int, Inspection> */
    public function inspections(): Collection
    {
        return $this->r->inspections->whereNotNull('completed_at')->sortBy('completed_at')->values();
    }

    /**
     * The latest version of every PDF of the booking.
     *
     * @return Collection<int, Document>
     */
    public function documents(): Collection
    {
        return Document::query()->where('reservation_id', $this->r->id)->orderBy('generated_at')->orderBy('id')->get()
            ->groupBy(fn (Document $d) => $d->type->value.$d->documentable_type.$d->documentable_id)
            ->map(fn (Collection $g) => $g->sortByDesc('version')->firstOrFail())->values();
    }

    /** @return Collection<int, EmailLog> */
    public function emails(): Collection
    {
        return EmailLog::query()->where('reservation_id', $this->r->id)->latest('created_at')->latest('id')->get();
    }

    /**
     * Changes, payments, overrides and notes on the booking and its records, newest first.
     *
     * @return list<array{what: string, detail: ?string, who: string, when: string}>
     */
    public function activity(int $limit = 40): array
    {
        $subjects = [
            [(new Reservation)->getMorphClass(), [$this->r->id]],
            [(new Payment)->getMorphClass(), $this->r->payments->pluck('id')->all()],
            [(new Deposit)->getMorphClass(), $this->r->deposits->pluck('id')->all()],
            [(new Refund)->getMorphClass(), $this->r->refunds()->pluck('id')->all()],
            [(new Inspection)->getMorphClass(), $this->r->inspections->pluck('id')->all()],
            [(new Agreement)->getMorphClass(), $this->r->agreements()->pluck('id')->all()],
            [(new DeliveryJob)->getMorphClass(), $this->r->deliveryJobs()->pluck('id')->all()],
            [(new BookingChange)->getMorphClass(), BookingChange::query()->where('reservation_id', $this->r->id)->pluck('id')->all()],
        ];

        return array_values(Activity::query()->with('causer')
            ->where(fn ($q) => collect($subjects)->each(fn ($s) => $q->orWhere(fn ($w) => $w->where('subject_type', $s[0])->whereIn('subject_id', $s[1] ?: [0]))))
            ->latest('id')->limit($limit)->get()
            ->map(fn (Activity $a) => [
                'what' => $this->describe($a),
                'detail' => $this->changes($a),
                'who' => $a->causer instanceof User ? $a->causer->name : 'System',
                'when' => $this->when($a->created_at),
            ])->all());
    }

    private function describe(Activity $a): string
    {
        $thing = Str::headline(class_basename((string) $a->subject_type));
        $thing = $thing === 'Reservation' ? 'Booking' : $thing;

        return match ($a->description) {
            'created' => $thing.' added',
            'updated' => $thing.' changed',
            'deleted' => $thing.' removed',
            default => $a->description,
        };
    }

    private function changes(Activity $a): ?string
    {
        $new = (array) ($a->attribute_changes['attributes'] ?? $a->properties['attributes'] ?? []);
        if ($new === [] || $a->description === 'created') {
            return null;
        }
        $keys = array_slice(array_keys($new), 0, 6);

        return collect($keys)->map(fn ($k) => str_replace('_', ' ', (string) $k).': '.$this->value($new[$k]))->implode(' · ');
    }

    private function value(mixed $v): string
    {
        return match (true) {
            $v === null => '—',
            is_bool($v) => $v ? 'yes' : 'no',
            is_scalar($v) => Str::limit((string) $v, 40),
            default => '…',
        };
    }

    /**
     * Who created each record, from the activity log.
     *
     * @param  array<int, int>  $ids
     * @return array<int, string>
     */
    private function creators(string $type, array $ids): array
    {
        return Activity::query()->with('causer')->where('subject_type', $type)->whereIn('subject_id', $ids ?: [0])
            ->where('description', 'created')->whereNotNull('causer_id')->get()
            ->mapWithKeys(fn (Activity $a) => [(int) $a->subject_id => (string) $a->causer?->getAttribute('name')])->all();
    }

    private function tone(string $status): string
    {
        return match ($status) {
            'succeeded', 'paid' => 'success',
            'failed', 'canceled', 'cancelled' => 'danger',
            'pending', 'processing', 'requires_payment_method', 'requires_action', 'requires_capture', 'requires_confirmation' => 'warning',
            default => 'neutral',
        };
    }

    private function when(?\DateTimeInterface $at): string
    {
        return $at ? CarbonImmutable::instance($at)->tz($this->tz)->format('M j, g:i A') : '—';
    }
}
