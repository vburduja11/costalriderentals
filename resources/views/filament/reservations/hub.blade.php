@php
    /** @var \App\Filament\Resources\Reservations\Pages\ViewReservation $this */
    /** @var \App\Domain\Reservations\BookingHub $hub */
    use App\Http\Controllers\Admin\DocumentController;
    use App\Filament\Resources\Inspections\InspectionResource;
    $tz = config('app.timezone');
    $photos = app(\App\Domain\Inspections\InspectionPhotos::class);
    $money = $hub->money();
    $inspections = $hub->inspections();
    $documents = $hub->documents();
    $emails = $hub->emails();
    $activity = $hub->activity();
@endphp
{{-- Spec I4 workspace parts: Payments & deposit, Inspections, Documents, Emails, Activity. Same cards as above. --}}
<section class="crr-ws-card crr-ws-card--wide" id="payments" data-test="payments">
    <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-credit-card" /></span><h3>Payments, refunds and deposit</h3></header>
    @forelse ($money as $m)
        <div class="crr-ws-row">
            <span>{{ $m['title'] }}<small class="crr-ws-muted" style="display:block">{{ $m['sub'] }}</small></span>
            <span class="crr-ws-row__end">
                <strong class="crr-ws-amount">{{ $m['amount'] }}</strong>
                <x-status-badge :tone="$m['tone']">{{ $m['status'] }}</x-status-badge>
                @if ($m['receipt'])<a class="crr-ws-link" href="{{ $m['receipt'] }}" target="_blank">{{ $m['kind'] === 'payment' ? 'Receipt' : ($m['kind'] === 'refund' ? 'Refund receipt' : 'Deposit PDF') }}</a>@endif
                @if ($m['stripe'])<a class="crr-ws-link" href="{{ $m['stripe'] }}" target="_blank" rel="noopener">View in Stripe</a>@endif
            </span>
        </div>
    @empty
        <p class="crr-ws-muted">No payments yet.</p>
    @endforelse
</section>

<section class="crr-ws-card crr-ws-card--wide" id="inspections" data-test="inspections">
    <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-clipboard-document-check" /></span><h3>Inspections</h3></header>
    @forelse ($inspections as $i)
        <div class="crr-ws-insp">
            <div class="crr-ws-row">
                <span><a class="crr-ws-link" href="{{ InspectionResource::getUrl('view', ['record' => $i]) }}">{{ $i->type->label() }} inspection</a>
                    <small class="crr-ws-muted" style="display:block">{{ $i->completed_at->tz($tz)->format('M j, g:i A') }} · {{ $i->performer?->name ?? '—' }}@if ($i->odometer !== null) · {{ number_format($i->odometer) }} mi @endif · fuel {{ \App\Models\Inspection::fuelLabel($i->fuel_eighths) }}</small></span>
                <span class="crr-ws-row__end">
                    @if ($i->document)<a class="crr-ws-link" href="{{ DocumentController::url($i->document) }}" target="_blank">Report PDF</a>@endif
                </span>
            </div>
            @if ($i->photos->isNotEmpty())
                <div class="crr-ws-thumbs">
                    @foreach ($i->photos->take(8) as $ph)
                        <a href="{{ $photos->url($ph) }}" target="_blank"><img src="{{ $photos->url($ph) }}" alt="{{ $i->type->label() }} photo" loading="lazy"></a>
                    @endforeach
                </div>
            @endif
            @if ($i->damages->isEmpty())
                <p class="crr-ws-muted">No damage marked.</p>
            @else
                @foreach ($i->damages as $dm)
                    <p class="crr-ws-note">{{ $dm->is_new ? 'New · ' : '' }}{{ $dm->summary() }}@if ($dm->charge_cents) · {{ \App\Support\Money::format($dm->charge_cents) }}@endif</p>
                @endforeach
            @endif
        </div>
    @empty
        <p class="crr-ws-muted">The pickup and return inspections appear here once they are done.</p>
    @endforelse
</section>

<div class="crr-ws-grid crr-ws-grid--two">
    <section class="crr-ws-card" id="documents" data-test="documents">
        <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-document-text" /></span><h3>Documents</h3></header>
        @forelse ($documents as $doc)
            <div class="crr-ws-row crr-ws-row--stack">
                <span>{{ $doc->type->label() }}<small class="crr-ws-muted" style="display:block">{{ $doc->filename() }} · {{ $doc->generated_at->tz($tz)->format('M j, g:i A') }}</small></span>
                <span class="crr-ws-row__end">
                    <a class="crr-ws-link" href="{{ DocumentController::url($doc) }}" target="_blank">View</a>
                    <a class="crr-ws-link" href="{{ DocumentController::url($doc, download: true) }}">Download</a>
                    {{ ($this->emailDocumentAction)(['document' => $doc->id]) }}
                    {{ ($this->regenerateDocumentAction)(['document' => $doc->id]) }}
                </span>
            </div>
        @empty
            <p class="crr-ws-muted">The agreement, inspection reports, confirmation, receipts and deposit papers appear here once they are made.</p>
        @endforelse
        <div class="crr-ws-actions">{{ $this->confirmationPdfAction }}</div>
    </section>
    <section class="crr-ws-card" id="emails" data-test="emails">
        <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-envelope" /></span><h3>Emails sent</h3></header>
        @forelse ($emails as $mail)
            <div class="crr-ws-row">
                <span>{{ ($this->emailPreviewAction)(['email' => $mail->id]) }}<small class="crr-ws-muted" style="display:block">{{ $mail->to }} · {{ $mail->created_at->tz($tz)->format('M j, g:i A') }}</small></span>
                <x-filament::badge :color="$mail->status === 'sent' ? 'success' : 'danger'" :tooltip="$mail->error">{{ $mail->status === 'sent' ? 'Sent' : 'Failed' }}</x-filament::badge>
            </div>
        @empty
            <p class="crr-ws-muted">No emails sent yet.</p>
        @endforelse
    </section>
</div>

<section class="crr-ws-card crr-ws-card--wide" id="activity" data-test="activity">
    <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-clock" /></span><h3>Activity</h3></header>
    @forelse ($activity as $a)
        <div class="crr-ws-row">
            <span>{{ $a['what'] }}@if ($a['detail'])<small class="crr-ws-muted" style="display:block">{{ $a['detail'] }}</small>@endif</span>
            <small class="crr-ws-muted crr-ws-row__end">{{ $a['who'] }} · {{ $a['when'] }}</small>
        </div>
    @empty
        <p class="crr-ws-muted">No activity yet.</p>
    @endforelse
</section>
