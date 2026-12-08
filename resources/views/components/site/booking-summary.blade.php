@props(['hold', 'quote', 'editVehicle' => true, 'dueNow' => null, 'heldUntil' => null])
@php
    use App\Domain\Booking\LineKind;
    use App\Support\Money;
    /** @var \App\Models\ReservationHold $hold */
    /** @var \App\Domain\Booking\Quote $quote */
    $class = $hold->vehicleClass;
    $photo = $class->photoUrl();
    $groups = [
        'Rental charges' => [LineKind::Rental, LineKind::AdditionalDriver, LineKind::Underage],
        'Optional extras' => [LineKind::Addon],
        'Pickup & return' => [LineKind::Delivery, LineKind::Collection],
        'Taxes & fees' => [LineKind::Surcharge, LineKind::Tax],
    ];
    $pickupPlace = $hold->pickupPlace?->name ?? 'Our office';
    $returnPlace = $hold->return_location_id ? ($hold->returnPlace?->name ?? 'Our office') : 'Same as pickup';
    $deposit = $class->deposit_cents;
    $pending = $quote->pending();
    $heldUntil ??= $hold->expires_at;
    $dueNow ??= $quote->totalCents();
@endphp
{{-- Figma "Reservation Summary". Sticky on desktop; on mobile it sits under the form. --}}
<aside {{ $attributes->merge(['class' => 'rounded-[20px] border border-ink-200 bg-white p-5 shadow-card lg:sticky lg:top-24']) }} aria-labelledby="summary-title">
    <h2 id="summary-title" class="font-display text-[20px] leading-7 font-bold">Your reservation</h2>

    <div class="mt-4 flex gap-3">
        <div class="h-[52px] w-[72px] shrink-0 overflow-hidden rounded-lg bg-aqua-100">
            @if ($photo)<img src="{{ $photo }}" alt="" class="size-full object-cover">@endif
        </div>
        <div class="min-w-0">
            <p class="t-h4 leading-6">{{ $class->displayTitle() }}</p>
            <p class="t-caption text-ink-500">{{ $class->name }} · {{ $class->displaySubtitle() }}</p>
            @if ($editVehicle)<a href="{{ route('book', ['pickup_date' => $hold->pickup_at->toDateString(), 'pickup_time' => $hold->pickup_at->format('H:i'), 'return_date' => $hold->return_at->toDateString(), 'return_time' => $hold->return_at->format('H:i')]) }}" class="t-caption font-semibold text-teal-700 hover:underline">Change vehicle</a>@endif
        </div>
    </div>

    <dl class="mt-4 space-y-2.5 rounded-xl bg-ink-50 p-3">
        <div><dt class="relative pl-[26px] t-caption text-ink-500"><x-site.icon name="calendar" class="absolute top-0.5 left-0 size-4 text-teal-600" />Pickup</dt><dd class="pl-[26px] t-label">{{ $hold->pickup_at->format('D, M j · g:i A') }}</dd></div>
        <div><dt class="relative pl-[26px] t-caption text-ink-500"><x-site.icon name="calendar" class="absolute top-0.5 left-0 size-4 text-teal-600" />Return</dt><dd class="pl-[26px] t-label">{{ $hold->return_at->format('D, M j · g:i A') }}</dd></div>
        <div><dt class="relative pl-[26px] t-caption text-ink-500"><x-site.icon name="pin" class="absolute top-0.5 left-0 size-4 text-teal-600" />Pickup · Return</dt><dd class="pl-[26px] t-label">{{ $pickupPlace }} → {{ $returnPlace }}</dd></div>
    </dl>

    <p class="mt-3 flex items-center gap-2 rounded-lg bg-aqua-100 px-3 py-2 t-caption text-teal-700"
       x-data="{ left: {{ max(0, (int) now()->diffInSeconds($heldUntil, false)) }}, get label() { const m = Math.floor(this.left / 60), s = this.left % 60; return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0'); } }"
       x-init="const t = setInterval(() => { if (--left <= 0) { clearInterval(t); window.location.reload(); } }, 1000)"
       role="timer" aria-live="off">
        <x-site.icon name="clock" class="size-4" />Vehicle held for you · <span x-text="label">{{ max(0, (int) ceil(now()->diffInSeconds($heldUntil, false) / 60)) }} min</span> left
    </p>

    <div class="mt-4 space-y-3">
        @foreach ($groups as $heading => $kinds)
            @php $lines = collect($kinds)->flatMap(fn ($k) => $quote->linesOf($k)); @endphp
            @if ($lines->isNotEmpty())
                <div>
                    <p class="t-caption tracking-[1.2px] text-ink-500 uppercase">{{ $heading }}</p>
                    <ul class="mt-1.5 space-y-1.5">
                        @foreach ($lines as $line)
                            <li class="flex items-start justify-between gap-3 text-[13px] leading-[18px]">
                                <span class="text-ink-500">{{ $line->description }}</span>
                                @if ($line->amountCents === null)
                                    <span class="shrink-0 font-medium text-warning-700">To be confirmed</span>
                                @else
                                    <span class="shrink-0 font-medium text-navy-900">{{ Money::format($line->amountCents) }}@unless($line->status->isApproved())<span class="ml-1 text-warning-700" title="{{ $line->status->label() }}">*</span>@endunless</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        @endforeach
    </div>

    <div class="mt-4 flex items-baseline justify-between border-t border-ink-200 pt-4">
        <p class="t-h4">Estimated rental total</p>
        <p class="t-price text-[22px]" data-test="summary-total">{{ Money::format($quote->totalCents()) }}</p>
    </div>

    <div class="mt-3 space-y-1.5 rounded-xl bg-sand-100 p-3 text-[13px] leading-[18px]">
        <p class="flex justify-between font-semibold text-teal-700"><span>Refundable security deposit</span><span>{{ $deposit === null ? 'To be confirmed' : Money::format($deposit) }}</span></p>
        <p class="flex justify-between font-semibold"><span>Due now</span><span data-test="summary-due-now">{{ Money::format($dueNow) }}</span></p>
        @if ($dueNow < $quote->totalCents())<p class="flex justify-between text-ink-500"><span>Balance before pickup</span><span>{{ Money::format($quote->totalCents() - $dueNow) }}</span></p>@endif
        <p class="pt-1 t-caption text-navy-900">Deposit is separate from rental charges and is released or refunded after return, per policy.</p>
    </div>

    @if ($pending !== [])
        <ul class="mt-3 space-y-1 rounded-xl border border-sand-400/60 bg-white p-3 t-caption text-warning-700" aria-label="Still being confirmed">
            @foreach ($pending as $note)<li class="flex gap-1.5"><span aria-hidden="true">•</span>{{ $note }}</li>@endforeach
        </ul>
    @endif

    {{ $slot }}

    <p class="mt-3 text-center t-caption text-ink-500">Final amounts are calculated by the booking system and confirmed before payment.</p>
</aside>
