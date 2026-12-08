@php
    $class = $hold->vehicleClass;
    $pending = collect($requirements)->contains(fn ($r) => ! $r['status']->isApproved());
    $place = fn ($p, $address) => trim(($p?->name ?? 'Our office').($address ? " · {$address}" : ''));
    $searchUrl = route('book', ['pickup_date' => $hold->pickup_at->toDateString(), 'pickup_time' => $hold->pickup_at->format('H:i'), 'return_date' => $hold->return_at->toDateString(), 'return_time' => $hold->return_at->format('H:i')]);
@endphp
<div class="bg-ink-50">
    <div class="site-container grid gap-8 py-8 lg:grid-cols-[1fr_400px] lg:py-10">
        <div>
            <a href="{{ route('book.drivers', $hold) }}" class="inline-flex items-center gap-1 t-label text-teal-700 hover:underline"><x-site.icon name="chevron-left" class="size-4" />Back to drivers</a>
            <p class="mt-5 t-eyebrow text-teal-600">Step 4 of 6</p>
            <h1 class="mt-2 t-display" data-test="review-title">Review your trip</h1>
            <p class="mt-2 t-body-lg text-ink-500">Check the details and the rental requirements before payment.</p>

            <div class="mt-6 grid gap-4 sm:grid-cols-2">
                @foreach ([
                    ['car', 'Vehicle', $searchUrl, [$class->displayTitle().' · '.$class->name, $class->displaySubtitle().' · '.$class->seats.' seats']],
                    ['calendar', 'Dates & location', $searchUrl, [$hold->pickup_at->format('D, M j · g:i A').' → '.$hold->return_at->format('D, M j · g:i A'), $place($hold->pickupPlace, $hold->pickup_address).' → '.($hold->return_location_id ? $place($hold->returnPlace, $hold->return_address) : 'same place')]],
                    ['sparkles', 'Extras', route('book.extras', $hold), $extras->isEmpty() ? ['No extras'] : [$extras->implode(' · ')]],
                    ['user', 'Drivers', route('book.drivers', $hold), [($renter['full_name'] ?? '').' (primary) · verification pending', ...array_map(fn ($d) => ($d['full_name'] ?? '').' · verification pending', $drivers)]],
                ] as [$icon, $title, $edit, $lines])
                    <section class="rounded-2xl border border-ink-200 bg-white p-4">
                        <div class="flex items-center justify-between">
                            <h2 class="flex items-center gap-2 t-label"><x-site.icon :name="$icon" class="size-[18px] text-teal-600" />{{ $title }}</h2>
                            <a href="{{ $edit }}" class="t-label text-teal-700 hover:underline">Edit<span class="sr-only"> {{ mb_strtolower($title) }}</span></a>
                        </div>
                        @foreach ($lines as $line)<p class="mt-2 t-small text-ink-500">{{ $line }}</p>@endforeach
                    </section>
                @endforeach
            </div>

            <section class="mt-6 rounded-[20px] border border-ink-200 bg-white p-5 sm:p-6" aria-labelledby="req-title">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="req-title" class="t-h3">Rental requirements</h2>
                    @if ($pending)<span class="pill bg-sand-100 text-warning-700"><span class="size-1.5 rounded-full bg-warning-700"></span>Draft · pending business &amp; legal approval</span>@endif
                </div>
                <p class="mt-1 t-small text-ink-500">Plain-language summary. The signed rental agreement is the binding document.@if($pending) Items marked “Confirm” must be approved by Coastal Ride before launch.@endif</p>
                <ul class="mt-4 divide-y divide-ink-200 border-t border-ink-200" data-test="requirements">
                    @foreach ($requirements as $r)
                        <li class="flex gap-4 py-4">
                            <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-aqua-100 text-teal-600"><x-site.icon :name="$r['icon']" class="size-[18px]" /></span>
                            <div class="flex-1"><h3 class="t-label">{{ $r['title'] }}</h3><p class="mt-0.5 t-small text-ink-500">{{ $r['text'] }}</p></div>
                            <x-site.policy-label :status="$r['status']" class="self-start" />
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="mt-5 flex gap-4 rounded-[20px] border border-dashed border-ink-300 bg-white p-5" aria-label="Optional protection products">
                <x-site.icon name="shield" class="mt-0.5 text-ink-500" />
                <div class="flex-1"><h2 class="t-label">Optional protection products</h2><p class="t-small text-ink-500">Nothing is offered here until Coastal Ride and its insurance and legal advisers approve specific products and wording.</p></div>
                <span class="pill self-start bg-ink-50 text-navy-900"><span class="size-1.5 rounded-full bg-navy-900"></span>Not offered yet</span>
            </section>

            <label class="mt-6 flex gap-3 t-small">
                <input type="checkbox" wire:model="acknowledged" class="mt-0.5 size-5 shrink-0 rounded accent-teal-600" data-test="acknowledge">
                <span>I have read the rental requirements and understand the full terms are in the rental agreement I will sign.</span>
            </label>
            @error('acknowledged')<p class="field-error ml-8" role="alert">{{ $message }}</p>@enderror
        </div>

        <div>
            <x-site.booking-summary :hold="$hold" :quote="$this->quote">
                @if ($ready)
                    <div class="mt-4 rounded-xl border border-success-700/30 bg-success-100 p-3 t-small text-navy-900" role="status" data-test="ready">
                        <p class="font-semibold text-success-700">Your trip is ready for payment.</p>
                        <p>Online payment opens in the next update. To book now, call or text {{ config('site.phone') }}.</p>
                    </div>
                @else
                    <button type="button" wire:click="proceed" class="btn-primary mt-4 w-full" data-test="continue">Continue to payment <x-site.icon name="arrow-right" /></button>
                @endif
            </x-site.booking-summary>
        </div>
    </div>
</div>
