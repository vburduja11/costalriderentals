@php
    use App\Support\Money;
    use App\Enums\DriverApprovalStatus as DA;
    use App\Enums\PaymentStatus as PS;
    use App\Enums\PaymentPurpose as PP;
    use App\Enums\DepositStatus as DS;
    use App\Enums\RefundStatus as RS;
    use App\Http\Controllers\Site\CustomerDocumentController as Docs;
    /** @var \App\Models\Reservation $r */
    $class = $r->vehicleClass;
    $photo = $class->photoUrl();
    $title = ($r->vehicle ? $r->vehicle->make.' '.$r->vehicle->model : $class->displayTitle());
    $place = $r->pickupPlace?->name ?? $site['address_line1'];
    $cancelled = $r->status === \App\Enums\ReservationStatus::Cancelled;
    $when = match (true) {
        $cancelled => 'Cancelled',
        $r->status === \App\Enums\ReservationStatus::CheckedOut => 'On the road · return '.$r->return_at->format('D, M j · g:i A'),
        in_array($r->status, [\App\Enums\ReservationStatus::Returned, \App\Enums\ReservationStatus::Closed], true) => 'Trip finished',
        $daysToPickup <= 0 => 'Pickup today',
        default => 'Pickup in '.trans_choice(':count day|:count days', $daysToPickup),
    };
    $pill = fn (string $tone) => match ($tone) {
        'green' => 'pill bg-success-100 text-success-700', 'gold' => 'pill bg-warning-100 text-warning-700',
        'red' => 'pill bg-danger-100 text-danger-700', default => 'pill bg-aqua-100 text-teal-700',
    };
    $paid = $r->payments->filter(fn ($p) => $p->status === PS::Succeeded && $p->purpose !== PP::DepositHold);
@endphp
<div id="main">
    {{-- Hero (Figma MB-02 115:2269) --}}
    <section class="bg-navy-900 pt-8 pb-8 text-white lg:pt-12">
        <div class="site-container">
            <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="t-eyebrow text-aqua-400">Reservation {{ $r->number }}</p>
                    <h1 class="mt-3 t-display text-white" data-test="manage-title">{{ $title }} · {{ $r->pickup_at->format('M j') }} – {{ $r->return_at->format('M j') }}</h1>
                    <p class="mt-2 t-body-lg text-ink-300">{{ $when }} · {{ $place }}</p>
                </div>
                <div class="flex flex-wrap gap-3">
                    @if ($agreement?->document)
                        <a href="{{ Docs::url($agreement->document, 7) }}" class="btn-ghost-light" data-test="download-agreement"><x-site.icon name="file" />Download agreement</a>
                    @endif
                    <a href="tel:{{ $site['phone_e164'] }}" class="btn-aqua"><x-site.icon name="chat" />Contact us</a>
                </div>
            </div>
            @unless ($cancelled)
                <ol class="mt-8 grid grid-cols-2 gap-3 rounded-2xl bg-navy-800 p-4 sm:grid-cols-4 lg:grid-cols-7" aria-label="Booking progress">
                    @foreach ($steps as $s)
                        <li class="flex items-center gap-2.5 t-caption {{ $s['done'] ? 'text-white' : 'text-ink-300' }}">
                            <span class="grid size-6 shrink-0 place-items-center rounded-full {{ $s['done'] ? 'bg-teal-600' : 'bg-navy-700' }}">@if ($s['done'])<x-site.icon name="check" class="size-3.5" />@endif</span>
                            {{ $s['label'] }}<span class="sr-only">{{ $s['done'] ? ' (done)' : ' (not yet)' }}</span>
                        </li>
                    @endforeach
                </ol>
            @endunless
        </div>
    </section>

    <div class="bg-ink-50">
        <div class="site-container grid gap-6 py-8 lg:grid-cols-[1fr_380px] lg:py-10">
            <div class="space-y-6">
                @if (session('manage.done'))
                    <p class="flex items-start gap-2 rounded-2xl border border-success-700/20 bg-success-100 p-4 t-small font-semibold text-success-700" role="status" data-test="done"><x-site.icon name="check-circle" class="mt-px size-5 shrink-0" />{{ session('manage.done') }}</p>
                @endif
                @if (session('manage.problem'))
                    <p class="flex items-start gap-2 rounded-2xl border border-danger-700/20 bg-danger-100 p-4 t-small font-semibold text-danger-700" role="alert"><x-site.icon name="alert" class="mt-px size-5 shrink-0" />{{ session('manage.problem') }}</p>
                @endif
                @if ($r->balance_cents > 0 && ! $cancelled)
                    <div class="card flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="t-h4">Balance due: {{ Money::format($r->balance_cents) }}</p>
                            <p class="t-small text-ink-500">Pay before pickup with any card.</p>
                        </div>
                        <button type="button" wire:click="payBalance" class="btn-primary" data-test="pay-balance"><x-site.icon name="card" />Pay {{ Money::format($r->balance_cents) }}</button>
                    </div>
                    <details class="card p-5" @if ($errors->has('partAmount')) open @endif data-test="pay-part">
                        <summary class="cursor-pointer t-body font-semibold text-teal-700">Pay part of the balance</summary>
                        <p class="mt-2 t-small text-ink-500">Splitting it between cards? Pay any amount from $1.00 up to {{ Money::format($r->balance_cents) }} with one card, then come back and pay the rest with another. Every card must be in your name or a listed driver’s name; we check at pickup.</p>
                        <form wire:submit="payPart" class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
                            <div class="flex-1">
                                <label for="partAmount" class="field-label">Amount for this card</label>
                                <div class="relative">
                                    <span class="pointer-events-none absolute inset-y-0 left-4 grid place-items-center text-ink-500" aria-hidden="true">$</span>
                                    <input id="partAmount" wire:model="partAmount" type="text" inputmode="decimal" autocomplete="off" placeholder="150.00"
                                        @class(['field pl-8', 'border-danger-700!' => $errors->has('partAmount')]) @error('partAmount') aria-invalid="true" @enderror aria-describedby="partAmount-error" data-test="part-amount">
                                </div>
                                @error('partAmount')<p id="partAmount-error" class="field-error" role="alert">{{ $message }}</p>@enderror
                            </div>
                            <button type="submit" class="btn-outline" data-test="pay-part-submit"><x-site.icon name="card" />Pay this amount</button>
                        </form>
                    </details>
                @endif

                {{-- Trip details --}}
                <section class="card p-5 sm:p-6" aria-labelledby="trip">
                    <div class="flex items-center justify-between gap-4">
                        <h2 id="trip" class="t-h3">Trip details</h2>
                        @if ($changeable)<button type="button" wire:click="open('dates')" class="btn-link text-[15px]">Request date change</button>@endif
                    </div>
                    <div class="mt-5 flex flex-col gap-4 sm:flex-row">
                        <div class="h-[116px] w-full shrink-0 overflow-hidden rounded-2xl bg-aqua-100 sm:w-[180px]">@if ($photo)<img src="{{ $photo }}" alt="" class="size-full object-cover">@endif</div>
                        <dl class="grid flex-1 grid-cols-1 gap-3 sm:grid-cols-2">
                            @foreach ([['Pickup', $r->pickup_at->format('D, M j · g:i A')], ['Return', $r->return_at->format('D, M j · g:i A')], ['Vehicle', $class->displayTitle().' or similar'], ['Location', $place]] as [$k, $v])
                                <div class="rounded-xl bg-ink-50 px-3 py-2.5"><dt class="t-eyebrow text-[11px] text-ink-500">{{ $k }}</dt><dd class="t-label">{{ $v }}</dd></div>
                            @endforeach
                        </dl>
                    </div>
                </section>

                {{-- Drivers --}}
                <section class="card p-5 sm:p-6" aria-labelledby="drivers">
                    <h2 id="drivers" class="t-h3">Drivers &amp; verification</h2>
                    <ul class="mt-3 divide-y divide-ink-200">
                        @foreach ($r->drivers as $d)
                            @php [$label, $tone] = match ($d->approval_status) { DA::Approved => ['Approved', 'green'], DA::NeedsNewPhoto => ['New photo needed', 'red'], DA::Rejected => ['Not approved', 'red'], default => ['Manual review', 'gold'] }; @endphp
                            <li class="flex items-center gap-3 py-4">
                                <span class="grid size-10 shrink-0 place-items-center rounded-full bg-navy-900 t-label text-white">{{ $d->initials() }}</span>
                                <div class="min-w-0 flex-1"><p class="t-label">{{ $d->fullName() }}</p><p class="t-caption text-ink-500">{{ $d->pivot->role === 'primary' ? 'Primary renter' : 'Additional driver' }}</p></div>
                                <span class="{{ $pill($tone) }}"><span class="size-1.5 rounded-full bg-current"></span>{{ $label }}</span>
                                @if ($d->approval_status === DA::NeedsNewPhoto)
                                    <button type="button" wire:click="open('license', {{ $d->id }})" class="btn-outline h-10 px-4 text-[14px]" data-test="new-photo">Upload photo</button>
                                @endif
                            </li>
                            @if ($d->approval_status === DA::NeedsNewPhoto && $d->rejection_reason)
                                <li class="flex items-start gap-2 rounded-xl bg-sand-100 p-3 t-caption text-navy-900"><x-site.icon name="clock" class="size-4 shrink-0 text-warning-700" />{{ $d->rejection_reason }}</li>
                            @endif
                        @endforeach
                    </ul>
                </section>

                {{-- Extras --}}
                <section class="card p-5 sm:p-6" aria-labelledby="extras">
                    <div class="flex items-center justify-between gap-4">
                        <h2 id="extras" class="t-h3">Extras</h2>
                        @if ($changeable)<button type="button" wire:click="open('extras')" class="btn-link text-[15px]">Request more equipment</button>@endif
                    </div>
                    @forelse ($r->addons as $a)
                        <div class="mt-3 flex items-center gap-3 border-t border-ink-200 pt-3">
                            <x-site.icon name="sparkles" class="size-5 text-teal-600" />
                            <div class="flex-1"><p class="t-label">{{ $a->addon->name }}</p><p class="t-caption text-ink-500">× {{ $a->quantity }}</p></div>
                            <span class="{{ $pill('green') }}"><span class="size-1.5 rounded-full bg-current"></span>Confirmed</span>
                        </div>
                    @empty
                        <p class="mt-3 t-small text-ink-500">No extras on this booking.</p>
                    @endforelse
                </section>

                {{-- Payments & deposit --}}
                <section class="card p-5 sm:p-6" aria-labelledby="payments">
                    <h2 id="payments" class="t-h3">Payments &amp; deposit</h2>
                    <ul class="mt-3 divide-y divide-ink-200">
                        @foreach ($paid as $p)
                            <li class="flex items-center gap-3 py-4">
                                <div class="flex-1"><p class="t-label">{{ match ($p->purpose) { PP::Booking => 'Rental payment', PP::Balance => 'Balance payment', PP::Extension => 'Date change', default => 'Extra charges' } }}</p>
                                    <p class="t-caption text-ink-500">{{ $p->paid_at?->format('M j') }} · {{ $p->cardLabel() }}</p></div>
                                <span class="t-label">{{ Money::format($p->captured_cents) }}</span>
                                <span class="{{ $pill('green') }}"><span class="size-1.5 rounded-full bg-current"></span>Paid</span>
                            </li>
                        @endforeach
                        @foreach ($r->deposits as $d)
                            @php [$label, $tone] = match ($d->status) { DS::Held, DS::Renewing => ['On hold', 'teal'], DS::Released, DS::Expired => ['Released', 'green'], DS::Captured, DS::PartiallyCaptured => ['Kept '.Money::format($d->captured_cents), 'gold'], DS::Failed => ['Card declined', 'red'], default => ['Scheduled', 'teal'] }; @endphp
                            <li class="flex items-center gap-3 py-4">
                                <div class="flex-1"><p class="t-label">Security deposit</p><p class="t-caption text-ink-500">Hold on your card{{ $d->held_at ? ' · '.$d->held_at->format('M j') : '' }}</p></div>
                                <span class="t-label">{{ Money::format($d->amount_cents) }}</span>
                                <span class="{{ $pill($tone) }}"><span class="size-1.5 rounded-full bg-current"></span>{{ $label }}</span>
                            </li>
                        @endforeach
                        @foreach ($r->refunds as $f)
                            <li class="flex items-center gap-3 py-4">
                                <div class="flex-1"><p class="t-label">Refund</p><p class="t-caption text-ink-500">{{ $f->reason->label() }} · {{ $f->created_at->format('M j') }}</p></div>
                                <span class="t-label">{{ Money::format($f->amount_cents) }}</span>
                                <span class="{{ $pill($f->status === RS::Succeeded ? 'green' : ($f->status === RS::Failed ? 'red' : 'gold')) }}"><span class="size-1.5 rounded-full bg-current"></span>{{ $f->status === RS::Succeeded ? 'Refunded' : ($f->status === RS::Failed ? 'Call us' : 'On the way') }}</span>
                            </li>
                        @endforeach
                        @if ($r->deposits->isEmpty() && $r->deposit_cents > 0 && ! $cancelled)
                            <li class="flex items-center gap-3 py-4">
                                <div class="flex-1"><p class="t-label">Security deposit</p><p class="t-caption text-ink-500">Hold on your card, as set out in your agreement</p></div>
                                <span class="t-label">{{ Money::format($r->deposit_cents) }}</span>
                                <span class="{{ $pill('teal') }}"><span class="size-1.5 rounded-full bg-current"></span>Scheduled</span>
                            </li>
                        @endif
                    </ul>
                </section>
            </div>

            <aside class="order-first space-y-6 lg:order-none">
                @unless ($cancelled)
                <section class="card p-5 sm:p-6" aria-labelledby="manage">
                    <h2 id="manage" class="t-h3">Manage</h2>
                    @php
                        $actions = array_filter([
                            $signUrl ? ['href' => $signUrl, 'icon' => 'file', 'title' => 'Sign your agreement', 'sub' => 'Online, in about 3 minutes', 'tone' => 'teal'] : null,
                            $changeable ? ['panel' => 'dates', 'icon' => 'calendar', 'title' => 'Change dates', 'sub' => 'Re-checks availability and price', 'tone' => 'teal'] : null,
                            $extendable ? ['panel' => 'extend', 'icon' => 'clock', 'title' => 'Extend rental', 'sub' => 'Request more days', 'tone' => 'teal'] : null,
                            $changeable ? ['panel' => 'extras', 'icon' => 'plus', 'title' => 'Add equipment', 'sub' => 'Subject to inventory', 'tone' => 'teal'] : null,
                            $changeable ? ['panel' => 'driver', 'icon' => 'user-plus', 'title' => 'Update drivers', 'sub' => 'Add a driver', 'tone' => 'teal'] : null,
                            $changeable ? ['panel' => 'cancel', 'icon' => 'x', 'title' => 'Cancel booking', 'sub' => 'See cancellation policy', 'tone' => 'red'] : null,
                        ]);
                    @endphp
                    <div class="mt-4 space-y-3">
                        @foreach ($actions as $a)
                            @if (isset($a['href']))
                                <a href="{{ $a['href'] }}" class="flex items-center gap-3 rounded-xl border border-ink-200 p-3.5 hover:border-teal-600" data-test="sign-online">@include('livewire.manage.action', ['a' => $a])</a>
                            @else
                                <button type="button" wire:click="open('{{ $a['panel'] }}')" class="flex w-full items-center gap-3 rounded-xl border border-ink-200 p-3.5 text-left hover:border-teal-600" data-test="open-{{ $a['panel'] }}">@include('livewire.manage.action', ['a' => $a])</button>
                            @endif
                        @endforeach
                    </div>
                    <p class="mt-4 t-caption text-ink-500">Changes that affect availability or price are re-checked and paid online before they apply.</p>
                </section>
                @endunless

                <section class="card p-5 sm:p-6" aria-labelledby="docs">
                    <h2 id="docs" class="t-h3">Documents</h2>
                    @php
                        $pickupIns = $r->inspections->first(fn ($i) => ! $i->isReturn());
                        $returnIns = $r->inspections->first(fn ($i) => $i->isReturn());
                        $docs = [
                            ['Rental agreement'.($agreement?->status === \App\Enums\AgreementStatus::Signed ? ' (signed)' : ''), $agreement?->document, $agreement?->document ? 'PDF · '.$agreement->document->generated_at->format('M j') : 'Ready after you sign'],
                            ['Pickup inspection', $pickupIns?->document, $pickupIns?->document ? 'PDF · '.$pickupIns->document->generated_at->format('M j') : 'Available after pickup'],
                            ['Return inspection & deposit', $returnIns?->document, $returnIns?->document ? 'PDF · '.$returnIns->document->generated_at->format('M j') : 'Available after return'],
                        ];
                        foreach (app(\App\Domain\Documents\MoneyDocuments::class)->forReservation($r) as $moneyDoc) {
                            $docs[] = [$moneyDoc->type->label().($moneyDoc->number ? ' · '.$moneyDoc->number : ''), $moneyDoc, 'PDF · '.$moneyDoc->generated_at->format('M j')];
                        }
                    @endphp
                    <ul class="mt-2 divide-y divide-ink-200">
                        @foreach ($docs as [$name, $doc, $sub])
                            <li class="flex items-center gap-3 py-4">
                                <x-site.icon name="file" class="size-5 text-teal-600" />
                                <div class="flex-1"><p class="t-label">{{ $name }}</p><p class="t-caption text-ink-500">{{ $sub }}</p></div>
                                @if ($doc)<a href="{{ Docs::url($doc, 7) }}" class="text-teal-600" aria-label="Download {{ $name }}"><x-site.icon name="arrow-right" class="size-5 rotate-90" /></a>@endif
                            </li>
                        @endforeach
                    </ul>
                </section>

                <section class="card p-5 sm:p-6">
                    <h2 class="t-h3">Need help?</h2>
                    <a href="tel:{{ $site['phone_e164'] }}" class="mt-3 flex items-center gap-2 t-label"><x-site.icon name="phone" class="size-4 text-teal-600" />Call or text {{ $site['phone'] }}</a>
                    <a href="{{ route('contact') }}" class="mt-2 flex items-center gap-2 t-label"><x-site.icon name="chat" class="size-4 text-teal-600" />Message us about this booking</a>
                </section>
            </aside>
        </div>
    </div>

    {{-- Panels: modal on desktop, sheet on phones (Figma MB-03, MB-M2) --}}
    @if ($panel)
        @include('livewire.manage.panel')
    @endif
</div>
