@php
    /** @var \App\Filament\Resources\Reservations\Pages\ViewReservation $this */
    use App\Domain\Reservations\ReservationProgress;
    use App\Enums\DeliveryJobStatus;
    use App\Enums\DriverApprovalStatus;
    use App\Enums\PaymentPurpose;
    use App\Enums\PaymentStatus;
    use App\Support\Money;
    $r = $this->reservation();
    $p = ReservationProgress::for($r);
    $next = $p->nextStep();
    $badge = $this->badge();
    $c = $r->customer;
    $agreement = $r->currentAgreement();
    $past = $c ? $c->reservations->where('id', '!=', $r->id)->whereIn('status', [\App\Enums\ReservationStatus::Returned, \App\Enums\ReservationStatus::Closed])->count() : 0;
    $paidWith = $r->payments->where('status', PaymentStatus::Succeeded)->where('purpose', '!=', PaymentPurpose::DepositHold)->sortByDesc('id')->first();
    $deposit = $r->deposits->sortByDesc('id')->first();
    $extras = $r->addons->map(fn ($a) => $a->addon->name.' ×'.$a->quantity)->implode(', ');
    $place = fn ($loc, $addr) => $addr ? (($addr['line1'] ?? '').(isset($addr['zip']) ? ' '.$addr['zip'] : '')) : ($loc?->name ?? 'Our office');
    $nextIcon = ['assign' => 'heroicon-o-key', 'driver' => 'heroicon-o-identification', 'pay-link' => 'heroicon-o-banknotes', 'sign' => 'heroicon-o-pencil',
        'check-out' => 'heroicon-o-key', 'check-in' => 'heroicon-o-arrow-uturn-left', 'deposit' => 'heroicon-o-lock-closed', 'refunds' => 'heroicon-o-arrow-uturn-left'][$next['action']] ?? 'heroicon-o-check-circle';
@endphp
<x-filament-panels::page>
    <div class="crr-ws">
        <div class="crr-ws__badge"><x-status-badge :tone="$badge['tone']" :icon="$badge['icon']">{{ $badge['label'] }}</x-status-badge> <span class="crr-ws__number">#{{ $r->number }}</span></div>

        <ol class="crr-ws-steps" aria-label="Progress">
            @foreach ($p->steps() as $i => $s)
                <li @class(['crr-ws-steps__item', 'is-'.$s['state']])>
                    <span class="crr-ws-steps__dot">@if ($s['state'] === 'done')<x-filament::icon icon="heroicon-m-check" class="crr-ws-steps__check" />@else{{ $i + 1 }}@endif</span>
                    <span class="crr-ws-steps__label">{{ $s['label'] }}</span>
                </li>
            @endforeach
        </ol>

        <section @class(['crr-ws-next', 'is-'.$next['tone']]) data-test="next-step">
            <span class="crr-ws-next__icon"><x-filament::icon :icon="$nextIcon" /></span>
            <div class="crr-ws-next__text">
                <p class="crr-ws-next__eyebrow">Next step</p>
                <h2 class="crr-ws-next__title">{{ $next['title'] }}</h2>
                <p class="crr-ws-next__body">{{ $next['body'] }}</p>
            </div>
            <div class="crr-ws-next__actions">
                {{-- Only buttons this booking allows: a hidden action drawn here would do nothing when tapped. --}}
                @foreach (match ($next['action']) {
                    'assign' => [$this->assignAction],
                    'driver' => [$this->driverAction],
                    'pay-link' => [$this->payLinkAction, $this->payHereAction, $this->recordCashAction, $this->overridePickupAction],
                    'sign' => [$this->insuranceAction, $this->signAction, $this->sendSignLinkAction],
                    'check-out' => [$this->insuranceAction, $this->checkOutAction, $this->depositCardAction],
                    'check-in' => [$this->missedPickupAction, $this->checkInAction],
                    'deposit', 'refunds' => [$this->moneyAction],
                    default => [],
                } as $nextAction)
                    @if ($nextAction->isVisible()) {{ $nextAction }} @endif
                @endforeach
            </div>
        </section>

        <div class="crr-ws-cards">
            <section class="crr-ws-card">
                <header class="crr-ws-card__head">
                    <span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-users" /></span>
                    <h3>Renter</h3>
                    @php $ok = $p->driversApproved(); @endphp
                    <x-status-badge :tone="$ok ? 'success' : 'warning'" :icon="$ok ? 'heroicon-o-check-circle' : 'heroicon-o-clock'">{{ $ok ? 'Approved' : 'License to review' }}</x-status-badge>
                </header>
                <dl class="crr-ws-card__rows">
                    <div><dt>Phone</dt><dd>{{ $c?->phone ?? '—' }}</dd></div>
                    <div><dt>Email</dt><dd>{{ $c?->email ?? '—' }}</dd></div>
                    @foreach ($r->drivers as $d)
                        <div><dt>{{ $d->pivot->role === 'primary' ? "Driver's license" : $d->fullName() }}</dt>
                            <dd>{{ $d->approval_status === DriverApprovalStatus::Approved ? 'Verified' : $d->approval_status->label() }} · hidden</dd></div>
                    @endforeach
                    <div><dt>Extra drivers</dt><dd>{{ max(0, $r->drivers->count() - 1) ?: 'None' }}</dd></div>
                    <div><dt>Past rentals</dt><dd>{{ $past }}</dd></div>
                </dl>
            </section>

            <section class="crr-ws-card">
                <header class="crr-ws-card__head">
                    <span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-truck" /></span>
                    <h3>Car and trip</h3>
                    <x-status-badge :tone="$r->vehicle ? 'success' : 'warning'" :icon="$r->vehicle ? 'heroicon-o-check-circle' : 'heroicon-o-clock'">{{ $r->vehicle ? 'Car assigned' : 'No car yet' }}</x-status-badge>
                </header>
                <dl class="crr-ws-card__rows">
                    <div><dt>Vehicle</dt><dd>{{ $r->vehicle ? $r->vehicle->make.' '.$r->vehicle->model.' · '.$r->vehicle->unit_number : $r->vehicleClass->name.' (any)' }}</dd></div>
                    <div><dt>Pickup</dt><dd>{{ $r->pickup_at->format('D, M j · g:i A') }}</dd></div>
                    <div><dt>Return</dt><dd>{{ $r->return_at->format('D, M j · g:i A') }}</dd></div>
                    <div><dt>From</dt><dd>{{ $place($r->pickupPlace, $r->pickup_address) }}</dd></div>
                    <div><dt>Back to</dt><dd>{{ $place($r->returnPlace, $r->return_address) }}</dd></div>
                    <div><dt>Extras</dt><dd>{{ $extras ?: 'None' }}</dd></div>
                    <div><dt>Miles included</dt><dd>@if ($r->miles_allowed !== null){{ number_format($r->miles_allowed) }}@else<x-policy-label :status="\App\Domain\Settings\SettingStatus::NeedsClientApproval" />@endif</dd></div>
                </dl>
            </section>

            <section class="crr-ws-card">
                <header class="crr-ws-card__head">
                    <span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-currency-dollar" /></span>
                    <h3>Money</h3>
                    <x-status-badge :tone="$r->balance_cents > 0 ? 'warning' : 'success'" :icon="$r->balance_cents > 0 ? 'heroicon-o-clock' : 'heroicon-o-check-circle'">{{ $r->balance_cents > 0 ? Money::format($r->balance_cents).' due' : 'Paid' }}</x-status-badge>
                </header>
                <dl class="crr-ws-card__rows">
                    @foreach ($r->lines->sortBy('sort') as $line)
                        <div><dt>{{ $line->description }}</dt><dd>{{ Money::format($line->amount_cents) }}</dd></div>
                    @endforeach
                    <div class="is-total"><dt>Total</dt><dd>{{ Money::format($r->total_cents) }}</dd></div>
                    <div><dt>Paid</dt><dd>{{ Money::format($r->paid_cents) }}</dd></div>
                    @if ($r->refunded_cents > 0)<div><dt>Refunded</dt><dd>−{{ Money::format($r->refunded_cents) }}</dd></div>@endif
                    <div><dt>Security deposit</dt><dd>@if ($deposit){{ Money::format($deposit->amount_cents) }} · {{ $deposit->status->label() }}@elseif ($r->deposit_cents > 0){{ Money::format($r->deposit_cents) }}@else<x-policy-label :status="\App\Domain\Settings\SettingStatus::NeedsClientApproval" />@endif</dd></div>
                    <div><dt>Paid with</dt><dd>{{ $paidWith?->cardLabel() ?? '—' }}</dd></div>
                </dl>
            </section>
        </div>

        @if ($r->deliveryJobs->isNotEmpty())
            <section class="crr-ws-card crr-ws-card--wide">
                <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-map-pin" /></span><h3>Delivery and collection</h3></header>
                <ul class="crr-ws-list">
                    @foreach ($r->deliveryJobs->sortBy('scheduled_at') as $job)
                        <li>
                            <span class="crr-stack">
                                <span class="crr-person__name">{{ $job->kind->label() }} · {{ $job->scheduled_at->tz(config('app.timezone'))->format('D, M j g:i A') }}</span>
                                <span class="crr-person__sub">{{ $job->addressLine() }}{{ $job->zone ? ' · '.$job->zone->name : '' }} · {{ $job->assignee?->name ?? 'No driver yet' }}{{ $job->notes ? ' · '.$job->notes : '' }}</span>
                            </span>
                            <x-status-badge :tone="match ($job->status) { DeliveryJobStatus::Done => 'success', DeliveryJobStatus::Cancelled => 'neutral', default => $job->assigned_to ? 'info' : 'warning' }">{{ $job->status === DeliveryJobStatus::ToDo && ! $job->assigned_to ? 'Assign driver' : $job->status->label() }}</x-status-badge>
                            @if ($job->status === DeliveryJobStatus::ToDo)
                                {{ ($this->assignJobAction)(['job' => $job->id]) }}
                                {{ ($this->completeJobAction)(['job' => $job->id]) }}
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <nav class="crr-ws-more" aria-label="More about this booking">
            <span>More:</span>
            @foreach ($r->inspections as $insp)
                <a href="{{ \App\Filament\Resources\Inspections\InspectionResource::getUrl('view', ['record' => $insp]) }}"><x-filament::icon icon="heroicon-o-clipboard-document-check" />{{ $insp->type->label() }} inspection</a>
            @endforeach
            @if ($agreement)
                <a href="{{ \App\Filament\Resources\Agreements\AgreementResource::getUrl('view', ['record' => $agreement]) }}"><x-filament::icon icon="heroicon-o-pencil" />Agreement</a>
            @endif
            @if (auth()->user()?->can(\App\Enums\StaffPermission::TakePayments->value))
                <a href="{{ \App\Filament\Resources\Payments\PaymentResource::getUrl('index', ['tab' => 'all', 'tableSearch' => $r->number]) }}"><x-filament::icon icon="heroicon-o-currency-dollar" />Payments</a>
            @endif
            @if ($c)
                <a href="{{ \App\Filament\Resources\Customers\CustomerResource::getUrl('view', ['record' => $c]) }}"><x-filament::icon icon="heroicon-o-user" />Customer & licenses</a>
            @endif
        </nav>

        @if ($r->customer && in_array($r->status, [\App\Enums\ReservationStatus::Confirmed, \App\Enums\ReservationStatus::CheckedOut], true))
            @php $insuranceProblem = \App\Domain\Customers\RenterInsurance::problem($r); @endphp
            <section @class(['crr-ws-card crr-ws-card--wide', 'crr-ws-override' => $insuranceProblem]) data-test="renter-insurance">
                <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-shield-check" /></span><h3>Renter’s insurance</h3></header>
                @if ($insuranceProblem)
                    <p class="crr-ws-note">{{ $insuranceProblem }}</p>
                @else
                    <p class="crr-ws-note">{{ $r->customer->insurance_company }} · policy ••••{{ mb_substr((string) $r->customer->insurance_policy_number, -4) }} · expires {{ $r->customer->insurance_expires->format('M j, Y') }}</p>
                @endif
            </section>
        @endif

        @if ($r->pickup_override_at)
            <section class="crr-ws-card crr-ws-card--wide crr-ws-override" data-test="pickup-override">
                <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-shield-exclamation" /></span>
                    <h3>Pickup allowed with {{ \App\Support\Money::format((int) $r->pickup_override_owed_cents) }} owed</h3></header>
                <p class="crr-ws-note">By {{ $r->pickupOverrider?->name ?? 'the owner' }} · {{ $r->pickup_override_at->tz(config('app.timezone'))->format('M j, g:i A') }} — “{{ $r->pickup_override_reason }}”</p>
            </section>
        @endif

        @if ($r->internal_notes || $r->customer_notes || $r->cancellation_reason)
            <section class="crr-ws-card crr-ws-card--wide">
                <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-chat-bubble-left-ellipsis" /></span><h3>Notes</h3></header>
                @if ($r->customer_notes)<p class="crr-ws-note"><strong>From the renter:</strong> {{ $r->customer_notes }}</p>@endif
                @if ($r->internal_notes)<p class="crr-ws-note"><strong>Office:</strong> {!! nl2br(e($r->internal_notes)) !!}</p>@endif
                @if ($r->cancellation_reason)<p class="crr-ws-note"><strong>{{ $r->status->label() }}:</strong> {{ $r->cancellation_reason }}</p>@endif
            </section>
        @endif

        @php
            $moneyDocs = app(\App\Domain\Documents\MoneyDocuments::class)->forReservation($r);
            $emails = \App\Models\EmailLog::where('reservation_id', $r->id)->latest('created_at')->latest('id')->limit(12)->get();
        @endphp
        <div class="crr-ws-grid crr-ws-grid--two">
            <section class="crr-ws-card" data-test="documents">
                <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-document-text" /></span><h3>Documents</h3></header>
                @forelse ($moneyDocs as $doc)
                    <div class="crr-ws-row"><span>{{ $doc->type->label() }}</span><a class="crr-ws-link" href="{{ \App\Http\Controllers\Admin\DocumentController::url($doc) }}" target="_blank">{{ $doc->filename() }}</a></div>
                @empty
                    <p class="crr-ws-muted">Confirmation, receipts and deposit papers appear here once they are emailed.</p>
                @endforelse
                <div class="crr-ws-actions">{{ $this->confirmationPdfAction }}</div>
            </section>
            <section class="crr-ws-card" data-test="emails">
                <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-envelope" /></span><h3>Emails</h3></header>
                @forelse ($emails as $mail)
                    <div class="crr-ws-row">
                        <span>{{ $mail->subject }}<small class="crr-ws-muted" style="display:block">{{ $mail->to }} · {{ $mail->created_at->tz(config('app.timezone'))->format('M j, g:i A') }}</small></span>
                        <x-filament::badge :color="$mail->status === 'sent' ? 'success' : 'danger'" :tooltip="$mail->error">{{ $mail->status === 'sent' ? 'Sent' : 'Failed' }}</x-filament::badge>
                    </div>
                @empty
                    <p class="crr-ws-muted">No emails sent yet.</p>
                @endforelse
            </section>
        </div>

        <p class="crr-ws-foot">Booked {{ $r->created_at->format('M j, Y g:i A') }} · {{ match ($r->source->value) { 'phone' => 'by phone', 'walk_in' => 'walk-in', default => 'online' } }}{{ $r->creator ? ' by '.$r->creator->name : '' }}</p>
    </div>
</x-filament-panels::page>
