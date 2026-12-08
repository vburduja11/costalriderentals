@php
    use App\Support\Money;
    $groups = collect(\App\Livewire\Booking\ExtrasStep::GROUPS)
        ->map(fn ($g, $key) => ['key' => $key, 'title' => $g[0], 'text' => $g[1], 'items' => $this->addons->filter(fn ($a) => in_array($a->icon, $g[2], true))])
        ->filter(fn ($g) => $g['items']->isNotEmpty());
    $ungrouped = $this->addons->reject(fn ($a) => collect(\App\Livewire\Booking\ExtrasStep::GROUPS)->flatMap(fn ($g) => $g[2])->contains($a->icon));
    if ($ungrouped->isNotEmpty()) {
        $groups->put('other', ['key' => 'other', 'title' => 'More extras', 'text' => '', 'items' => $ungrouped]);
    }
    $priceStatus = app(\App\Domain\Settings\Policy::class)->status('booking.addon_prices');
@endphp
<div class="bg-ink-50">
    <div class="site-container grid gap-8 py-8 lg:grid-cols-[1fr_400px] lg:py-10">
        <div>
            <a href="{{ route('book', ['pickup_date' => $hold->pickup_at->toDateString(), 'pickup_time' => $hold->pickup_at->format('H:i'), 'return_date' => $hold->return_at->toDateString(), 'return_time' => $hold->return_at->format('H:i')]) }}" class="inline-flex items-center gap-1 t-label text-teal-700 hover:underline"><x-site.icon name="chevron-left" class="size-4" />Back to vehicles</a>
            <p class="mt-5 t-eyebrow text-teal-600">Step 2 of 6</p>
            <h1 class="mt-2 t-display">Enhance your trip</h1>
            <p class="mt-2 max-w-[640px] t-body-lg text-ink-500">Add car seats, beach gear and handy extras. Everything is optional, priced for your dates, and reserved alongside your vehicle.</p>

            @if ($groups->count() > 1)
                <div class="mt-6 flex flex-wrap gap-2" role="group" aria-label="Show extras">
                    <button type="button" class="chip" aria-pressed="{{ $group === 'all' ? 'true' : 'false' }}" wire:click="$set('group', 'all')">All extras</button>
                    @foreach ($groups as $g)
                        <button type="button" class="chip" aria-pressed="{{ $group === $g['key'] ? 'true' : 'false' }}" wire:click="$set('group', '{{ $g['key'] }}')">{{ $g['title'] }}</button>
                    @endforeach
                </div>
            @endif

            @forelse ($groups as $g)
                @continue($group !== 'all' && $group !== $g['key'])
                <section class="mt-8" aria-labelledby="group-{{ $g['key'] }}">
                    <h2 id="group-{{ $g['key'] }}" class="font-display text-[22px] leading-[30px] font-bold">{{ $g['title'] }}</h2>
                    @if ($g['text'])<p class="t-small text-ink-500">{{ $g['text'] }}</p>@endif
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($g['items'] as $addon)
                            @php
                                $n = (int) ($qty[$addon->id] ?? 0);
                                $limit = $this->limitFor($addon);
                                $unavailable = $limit === 0 && $n === 0;
                                $unit = $addon->pricing_model?->value === 'per_day' ? 'Per day' : ($addon->pricing_model ? 'Per rental' : 'Price to be confirmed');
                            @endphp
                            <article @class(['flex flex-col overflow-hidden rounded-2xl border bg-white transition', 'border-[1.5px] border-teal-600 shadow-card' => $n > 0, 'border-ink-200' => $n === 0, 'opacity-80' => $unavailable]) data-test="addon-{{ $addon->slug }}">
                                <div class="relative grid h-[88px] place-items-center bg-aqua-100 text-teal-600">
                                    <x-site.icon :name="$addon->icon" class="size-9" stroke="1.5" />
                                    @if ($n > 0)<span class="pill absolute top-2.5 left-2.5 bg-success-100 text-success-700"><span class="size-1.5 rounded-full bg-success-700"></span>Added × {{ $n }}</span>@endif
                                </div>
                                <div class="flex flex-1 flex-col gap-1 p-4">
                                    <h3 class="t-h4">{{ $addon->name }}</h3>
                                    @if ($addon->description)<p class="t-caption text-ink-500">{{ $addon->description }}</p>@endif
                                    <p class="t-caption text-teal-700">{{ $unit }}{{ $addon->taxable ? ' · taxable' : '' }} · max {{ $addon->max_per_reservation }}</p>
                                    <div class="mt-auto flex items-end justify-between gap-3 pt-3">
                                        <div>
                                            @if ($addon->price_cents === null || $addon->pricing_model === null)
                                                <p class="t-label text-warning-700">To be confirmed</p>
                                            @else
                                                <p class="font-display text-[18px] font-extrabold">{{ Money::format($addon->price_cents) }}</p>
                                                @unless ($priceStatus->isApproved())<p class="t-caption text-warning-700">Price to be confirmed</p>@endunless
                                            @endif
                                        </div>
                                        @if ($unavailable)
                                            <span class="pill bg-danger-100 text-danger-700"><span class="size-1.5 rounded-full bg-danger-700"></span>Unavailable</span>
                                        @else
                                            <div class="flex items-center gap-2" role="group" aria-label="{{ $addon->name }} quantity">
                                                <button type="button" wire:click="change({{ $addon->id }}, -1)" @disabled($n === 0) class="grid size-9 place-items-center rounded-full border border-ink-300 text-navy-900 disabled:border-ink-200 disabled:text-ink-300" aria-label="Remove one {{ $addon->name }}"><x-site.icon name="minus" class="size-4" /></button>
                                                <output class="w-5 text-center t-label" aria-live="polite" data-test="qty-{{ $addon->slug }}">{{ $n }}</output>
                                                <button type="button" wire:click="change({{ $addon->id }}, 1)" @disabled($n >= $limit) class="grid size-9 place-items-center rounded-full bg-teal-600 text-white disabled:bg-ink-200 disabled:text-ink-500" aria-label="Add one {{ $addon->name }}" data-test="add-{{ $addon->slug }}"><x-site.icon name="plus" class="size-4" /></button>
                                            </div>
                                        @endif
                                    </div>
                                    @if (isset($errorsFor[$addon->id]))<p class="mt-2 t-caption text-danger-700" role="alert">{{ $errorsFor[$addon->id] }}</p>@endif
                                    @if (! $unavailable && $n < $addon->max_per_reservation && $n >= $limit)<p class="mt-2 t-caption text-ink-500">That’s all we have for your dates.</p>@endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @empty
                <p class="mt-8 rounded-2xl border border-ink-200 bg-white p-6 t-body text-ink-500">No extras are offered online right now. You can continue to the next step.</p>
            @endforelse

            <p class="mt-8 flex gap-3 rounded-2xl border border-ink-200 bg-white p-4 t-small text-ink-500">
                <x-site.icon name="info" class="mt-0.5 text-teal-600" />Equipment is reserved from its own inventory, separate from vehicles, so the same item can never be promised twice.
            </p>
        </div>

        <div>
            <x-site.booking-summary :hold="$hold" :quote="$this->quote">
                <button type="button" wire:click="continue" class="btn-primary mt-4 w-full" data-test="continue">Continue to drivers <x-site.icon name="arrow-right" /></button>
            </x-site.booking-summary>
            <p class="mt-3 text-center"><button type="button" wire:click="continue" class="t-label text-teal-700 hover:underline">Skip extras for now</button></p>
        </div>
    </div>
</div>
