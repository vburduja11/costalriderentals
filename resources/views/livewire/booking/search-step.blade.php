@php
    use App\Support\Money;
    $classes = \App\Models\VehicleClass::query()->bookable()->get(['id', 'name', 'slug', 'seats']);
    $countFor = fn (string $slug) => collect($this->results)->filter(fn ($r) => $r['class']->slug === $slug && $r['free'] > 0)->count();
    $placeLabel = function (\App\Models\Location $p) {
        return match ($p->fee_type) {
            \App\Enums\LocationFeeType::Free => 'Free',
            \App\Enums\LocationFeeType::Flat => $p->delivery_fee_cents === null ? 'Fee to be confirmed' : Money::format($p->delivery_fee_cents).' each way',
            \App\Enums\LocationFeeType::Zone => 'Fee by area — enter the ZIP',
            \App\Enums\LocationFeeType::Quote => 'Quoted by phone',
        };
    };
    $field = 'relative flex h-[56px] items-center gap-3 rounded-[14px] border border-ink-300 bg-white px-4 focus-within:border-teal-600 focus-within:ring-2 focus-within:ring-teal-600/25';
@endphp
<div x-data="{ edit: false }">
    {{-- Phones: Figma M02 "Results header" — the trip in one line, Edit opens the full search. --}}
    <section class="border-b border-ink-200 bg-white md:hidden" aria-label="Your trip">
        <div class="flex items-center gap-3 px-4 py-3">
            <div class="min-w-0 flex-1">
                <h1 class="truncate text-[15px] leading-5 font-semibold text-navy-900">
                    @if ($this->problems === [])
                        {{ $this->window->pickupAt->format('M j') }} – {{ $this->window->returnAt->format('M j') }} · {{ $this->results[0]['days'] ?? 0 }} {{ str('day')->plural($this->results[0]['days'] ?? 0) }}
                    @else
                        Choose your dates
                    @endif
                </h1>
                <p class="truncate t-caption text-ink-500">{{ $this->pickupPlace?->name }} · {{ \Carbon\Carbon::createFromFormat('H:i', $pickupTime)->format('g:i A') }}</p>
            </div>
            <button type="button" @click="edit = !edit" :aria-expanded="edit" aria-controls="trip-form" class="flex h-10 items-center gap-1.5 rounded-full bg-ink-50 px-3.5 t-label text-navy-900" data-test="edit-trip">
                <x-site.icon name="calendar" class="size-[18px] text-teal-600" /><span x-text="edit ? 'Done' : 'Edit'">Edit</span>
            </button>
        </div>
        <div class="flex gap-2 overflow-x-auto px-4 pb-3 [scrollbar-width:none]" role="group" aria-label="Filter by vehicle type">
            <button type="button" wire:click="clearFilters" class="shrink-0 rounded-full px-3 py-1.5 t-caption {{ $types === [] && ! $passengers ? 'bg-navy-900 text-white' : 'bg-ink-50 text-navy-900' }}" aria-pressed="{{ $types === [] && ! $passengers ? 'true' : 'false' }}">All</button>
            @foreach ($classes as $c)
                @php $on = in_array($c->slug, $types, true); @endphp
                <button type="button" wire:click="toggleType('{{ $c->slug }}')" class="shrink-0 rounded-full px-3 py-1.5 t-caption {{ $on ? 'bg-navy-900 text-white' : 'bg-ink-50 text-navy-900' }}" aria-pressed="{{ $on ? 'true' : 'false' }}">{{ $c->name }}</button>
            @endforeach
            <button type="button" wire:click="$set('passengers', {{ $passengers === 7 ? 'null' : 7 }})" class="shrink-0 rounded-full px-3 py-1.5 t-caption {{ $passengers === 7 ? 'bg-navy-900 text-white' : 'bg-ink-50 text-navy-900' }}" aria-pressed="{{ $passengers === 7 ? 'true' : 'false' }}">7+ seats</button>
        </div>
    </section>

    {{-- Search band (always on tablet and desktop; on phones only while editing) --}}
    <section id="trip-form" class="bg-navy-900 pt-8 pb-10 text-white max-md:pt-4 max-md:pb-5 lg:pt-10 lg:pb-12" :class="edit ? '' : 'max-md:hidden'">
        <div class="site-container">
            <div class="hidden flex-col gap-3 md:flex lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p class="t-eyebrow text-aqua-400">Step 1 of 6 · Choose your vehicle</p>
                    <h1 class="mt-2 t-display">Find your ride for the coast</h1>
                </div>
                <p class="flex items-center gap-2 self-start rounded-full bg-white/10 px-3 py-1.5 t-caption text-ink-300 lg:self-auto"><x-site.icon name="info" class="size-4" />Prices and availability update live for your dates</p>
            </div>

            <form wire:submit="$refresh" @submit="edit = false" class="mt-0 grid md:mt-6 gap-3 rounded-[20px] bg-white p-3 text-navy-900 shadow-card-hover md:grid-cols-2 xl:grid-cols-[1.2fr_1fr_1fr_1.2fr_auto]" aria-label="Trip details">
                <label class="{{ $field }}">
                    <x-site.icon name="pin" class="text-teal-600" />
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span class="t-caption text-ink-500">Pickup location</span>
                        <select wire:model.live="pickupPlaceId" class="w-full truncate border-0 bg-transparent p-0 pr-6 t-label focus:ring-0 focus:outline-none" data-test="pickup-place">
                            @foreach ($this->places as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                    </span>
                    <x-site.icon name="chevron-down" class="pointer-events-none absolute right-3 size-4" />
                </label>
                <div class="{{ $field }}">
                    <x-site.icon name="calendar" class="text-teal-600" />
                    <span class="flex min-w-0 flex-1 flex-col">
                        <label for="pickup-date" class="t-caption text-ink-500">Pickup</label>
                        <span class="flex items-center gap-1">
                            <input id="pickup-date" type="date" wire:model.live.debounce.400ms="pickupDate" min="{{ now()->toDateString() }}" class="min-w-0 flex-1 border-0 bg-transparent p-0 t-label focus:ring-0 focus:outline-none" data-test="pickup-date">
                            <select wire:model.live="pickupTime" aria-label="Pickup time" class="border-0 bg-transparent p-0 t-label focus:ring-0 focus:outline-none">
                                @foreach ($this->timeOptions() as $t)<option value="{{ $t }}">{{ \Carbon\Carbon::createFromFormat('H:i', $t)->format('g:i A') }}</option>@endforeach
                            </select>
                        </span>
                    </span>
                </div>
                <div class="{{ $field }}">
                    <x-site.icon name="calendar" class="text-teal-600" />
                    <span class="flex min-w-0 flex-1 flex-col">
                        <label for="return-date" class="t-caption text-ink-500">Return</label>
                        <span class="flex items-center gap-1">
                            <input id="return-date" type="date" wire:model.live.debounce.400ms="returnDate" min="{{ $pickupDate }}" class="min-w-0 flex-1 border-0 bg-transparent p-0 t-label focus:ring-0 focus:outline-none" data-test="return-date">
                            <select wire:model.live="returnTime" aria-label="Return time" class="border-0 bg-transparent p-0 t-label focus:ring-0 focus:outline-none">
                                @foreach ($this->timeOptions() as $t)<option value="{{ $t }}">{{ \Carbon\Carbon::createFromFormat('H:i', $t)->format('g:i A') }}</option>@endforeach
                            </select>
                        </span>
                    </span>
                </div>
                <label class="{{ $field }}">
                    <x-site.icon name="pin" class="text-teal-600" />
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span class="t-caption text-ink-500">Return location</span>
                        <select wire:model.live="returnPlaceId" class="w-full truncate border-0 bg-transparent p-0 pr-6 t-label focus:ring-0 focus:outline-none">
                            <option value="">Same as pickup</option>
                            @foreach ($this->places as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach
                        </select>
                    </span>
                    <x-site.icon name="chevron-down" class="pointer-events-none absolute right-3 size-4" />
                </label>
                <button type="submit" class="btn-primary h-[56px] md:col-span-2 xl:col-span-1"><x-site.icon name="refresh" wire:loading.class="animate-spin" />Update</button>
            </form>

            {{-- 01c: hotels and addresses need a ZIP to find the zone --}}
            @if ($this->needsAddress($this->pickupPlace) || $this->needsAddress($this->returnPlace))
                <div class="mt-3 grid gap-3 rounded-[20px] bg-white/10 p-3 md:grid-cols-2">
                    @foreach ([['pickup', $this->pickupPlace], ['return', $this->returnPlace]] as [$which, $place])
                        @if ($this->needsAddress($place))
                            <fieldset class="grid grid-cols-[1fr_120px] gap-2">
                                <legend class="col-span-2 mb-1 t-label">{{ ucfirst($which) }}: {{ $place->name }}</legend>
                                <div>
                                    <label for="{{ $which }}-address" class="sr-only">{{ ucfirst($which) }} street address</label>
                                    <input id="{{ $which }}-address" wire:model.blur="{{ $which }}Address" type="text" autocomplete="street-address" placeholder="Hotel name or street address" class="field">
                                    @error($which.'Address')<p class="field-error text-[#ffb4ab]!">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <label for="{{ $which }}-zip" class="sr-only">{{ ucfirst($which) }} ZIP code</label>
                                    <input id="{{ $which }}-zip" wire:model.live.debounce.500ms="{{ $which }}Zip" type="text" inputmode="numeric" autocomplete="postal-code" maxlength="5" placeholder="ZIP" class="field" data-test="{{ $which }}-zip">
                                    @error($which.'Zip')<p class="field-error text-[#ffb4ab]!">{{ $message }}</p>@enderror
                                </div>
                            </fieldset>
                        @endif
                    @endforeach
                </div>
            @endif
            <p class="mt-3 flex flex-wrap gap-x-5 gap-y-1 t-caption text-ink-300">
                @foreach ($this->places as $p)<span>{{ $p->name }}: <span class="text-white">{{ $placeLabel($p) }}</span></span>@endforeach
            </p>
        </div>
    </section>

    <section class="bg-ink-50 pt-3 pb-8 md:pt-8 lg:py-10">
        <div class="site-container grid gap-6 lg:grid-cols-[260px_1fr] lg:gap-8">
            {{-- Filters --}}
            <aside x-data="{ open: window.matchMedia('(min-width: 1024px)').matches }" class="hidden self-start md:block rounded-[20px] border border-ink-200 bg-white p-5 lg:sticky lg:top-24">
                <div class="flex items-center justify-between">
                    <button type="button" class="flex items-center gap-2 t-h4" @click="open = !open" :aria-expanded="open" aria-controls="filters-panel"><x-site.icon name="filters" />Filters</button>
                    <button type="button" wire:click="clearFilters" class="t-label text-teal-700 hover:underline">Clear all</button>
                </div>
                <div id="filters-panel" x-show="open" x-collapse class="mt-5 space-y-6">
                    <fieldset>
                        <legend class="t-caption tracking-[1.2px] text-ink-500 uppercase">Vehicle type</legend>
                        <div class="mt-3 space-y-2.5">
                            @foreach ($classes as $c)
                                <label class="flex cursor-pointer items-center gap-2.5 t-small">
                                    <input type="checkbox" class="size-[18px] rounded border-ink-300 text-teal-600 accent-teal-600 focus:ring-teal-600" @checked(in_array($c->slug, $types, true)) wire:click="toggleType('{{ $c->slug }}')" data-test="type-{{ $c->slug }}">
                                    {{ $c->name }} ({{ $countFor($c->slug) }})
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    <fieldset>
                        <legend class="t-caption tracking-[1.2px] text-ink-500 uppercase">Passengers</legend>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ([2, 4, 5, 7, 8] as $n)
                                <button type="button" class="chip h-9 px-3.5 py-0" aria-pressed="{{ $passengers === $n ? 'true' : 'false' }}" wire:click="$set('passengers', {{ $passengers === $n ? 'null' : $n }})">{{ $n }}+</button>
                            @endforeach
                        </div>
                    </fieldset>
                </div>
            </aside>

            <div>
                @if ($notice)
                    <div class="mb-4 flex gap-3 rounded-2xl border border-warning-700/30 bg-warning-100 p-4 t-small text-navy-900" role="status" data-test="notice">
                        <x-site.icon name="clock" class="text-warning-700" />{{ $notice }}
                    </div>
                @endif
                @if ($selectError)
                    <div class="mb-4 flex gap-3 rounded-2xl border border-danger-700/30 bg-danger-100 p-4 t-small text-navy-900" role="alert" data-test="select-error">
                        <x-site.icon name="alert" class="text-danger-700" />{{ $selectError }}
                    </div>
                @endif

                @if ($this->problems !== [])
                    <div class="rounded-2xl border border-danger-700/30 bg-white p-6" role="alert" data-test="date-problems">
                        <p class="flex items-center gap-2 t-h4 text-danger-700"><x-site.icon name="alert" />Those dates don’t work</p>
                        <ul class="mt-2 list-disc space-y-1 pl-6 t-small text-navy-900">@foreach ($this->problems as $p)<li>{{ $p }}</li>@endforeach</ul>
                    </div>
                @else
                    <div class="flex items-center justify-between gap-3 sm:items-start">
                        <div>
                            <h2 class="t-caption text-ink-500 sm:font-display sm:text-[22px] sm:leading-[30px] sm:font-bold sm:tracking-normal sm:text-navy-900" data-test="results-title">
                                {{ count($this->shown) }} {{ str('vehicle')->plural(count($this->shown)) }} for {{ $this->window->pickupAt->format('M j') }} – {{ $this->window->returnAt->format('M j') }}
                            </h2>
                            <p class="mt-1 hidden items-center gap-2 t-small text-ink-500 sm:flex">{{ $this->results[0]['days'] ?? 0 }} {{ str('day')->plural($this->results[0]['days'] ?? 0) }} · rates include all days in your trip <x-site.sample-badge label="Sample rates" /></p>
                        </div>
                        <label class="relative flex h-8 items-center rounded-full pr-6 t-caption text-teal-700 sm:h-11 sm:border sm:border-ink-300 sm:bg-white sm:pr-9 sm:pl-4 sm:t-label sm:text-navy-900">
                            <span class="sr-only">Sort</span>
                            <select wire:model.live="sort" class="appearance-none border-0 bg-transparent p-0 text-[12px] font-semibold text-teal-700 focus:ring-0 focus:outline-none sm:t-label sm:text-navy-900">
                                <option value="recommended">Sort: Recommended</option>
                                <option value="price_low">Sort: Price low to high</option>
                                <option value="price_high">Sort: Price high to low</option>
                            </select>
                            <x-site.icon name="chevron-down" class="pointer-events-none absolute right-3 size-4" />
                        </label>
                    </div>

                    @if ($types !== [] || $passengers)
                        <div class="mt-3 hidden flex-wrap gap-2 md:flex">
                            @foreach ($classes->whereIn('slug', $types) as $c)
                                <button type="button" wire:click="toggleType('{{ $c->slug }}')" class="pill bg-aqua-100 text-teal-700">{{ $c->name }} <x-site.icon name="x" class="size-3" /><span class="sr-only">remove filter</span></button>
                            @endforeach
                            @if ($passengers)<button type="button" wire:click="$set('passengers', null)" class="pill bg-aqua-100 text-teal-700">{{ $passengers }}+ passengers <x-site.icon name="x" class="size-3" /><span class="sr-only">remove filter</span></button>@endif
                        </div>
                    @endif

                    @if ($this->placeProblems !== [])
                        <div class="mt-4 rounded-2xl border border-sand-400 bg-sand-100 p-4 t-small" role="status" data-test="place-problems">
                            @foreach ($this->placeProblems as $p)<p class="flex gap-2"><x-site.icon name="pin" class="size-4 text-warning-700" />{{ $p }}</p>@endforeach
                        </div>
                    @endif

                    {{-- While dates, places or filters reload: a car drives down the road instead of a spinner. --}}
                    <div wire:loading.delay.flex wire:target="$refresh, pickupPlaceId, returnPlaceId, pickupDate, pickupTime, returnDate, returnTime, toggleType, clearFilters, passengers"
                         class="mt-4 hidden flex-col items-center gap-1.5" role="status">
                        <div class="road-loader"><span class="lane"></span><x-site.road-car /></div>
                        <p class="t-caption text-ink-500">Finding cars for your dates…</p>
                    </div>
                    <div class="mt-3 grid gap-3 sm:mt-5 sm:grid-cols-2 sm:gap-5 xl:grid-cols-3" wire:loading.class="opacity-60">
                        @forelse ($this->shown as $row)
                            @php $c = $row['class']; $free = $row['free']; $photo = $c->photoUrl(); @endphp
                            <article @class(['relative flex items-center gap-3 overflow-hidden rounded-[20px] border bg-white py-2.5 pr-3 pl-2.5 shadow-card sm:flex-col sm:items-stretch sm:gap-0 sm:p-0', 'border-ink-200' => $free > 0, 'border-ink-200 opacity-90' => $free === 0]) data-test="result-{{ $c->slug }}">
                                <div @class(['h-[92px] w-[116px] shrink-0 overflow-hidden rounded-[14px] bg-aqua-100 sm:aspect-[400/228] sm:h-auto sm:w-auto sm:rounded-none', 'opacity-45 sm:opacity-60' => $free === 0])>
                                    @if ($photo)<img src="{{ $photo }}" alt="{{ $c->displayTitle() }}" class="size-full object-cover" loading="lazy">@endif
                                </div>
                                {{-- Phones --}}
                                <div class="flex min-w-0 flex-1 flex-col items-start gap-[3px] sm:hidden">
                                    <p class="t-caption font-semibold text-teal-700">{{ $c->name }}</p>
                                    <h3 class="font-display text-[16px] leading-5 font-bold">{{ $c->displayTitle() }}</h3>
                                    <p class="t-caption text-ink-500">{{ $c->seats }} seats · {{ $c->bags }} {{ str('bag')->plural($c->bags) }} · {{ $c->transmission === 'Automatic' ? 'Auto' : $c->transmission }}</p>
                                    @if ($free > 0)
                                        <p class="flex items-baseline gap-1.5 whitespace-nowrap"><span class="t-h4">{{ Money::format($c->daily_rate_cents, short: true) }}</span><span class="t-caption text-ink-500">/day · est. {{ Money::format($row['total'], short: true) }}</span></p>
                                        @if ($free === 1)<span class="pill mt-0.5 bg-sand-100 font-semibold text-warning-700"><span class="size-1.5 rounded-full bg-warning-700"></span>Only 1 left</span>@endif
                                    @else
                                        <span class="pill mt-0.5 bg-danger-100 font-semibold text-danger-700"><span class="size-1.5 rounded-full bg-danger-700"></span>{{ $row['next'] ? 'Booked · next '.$row['next']->format('M j') : 'Booked for these dates' }}</span>
                                        @if ($row['next'])<button type="button" wire:click="moveTo('{{ $row['next']->toDateString() }}')" class="t-caption font-semibold text-teal-700 underline">Change dates</button>@endif
                                    @endif
                                </div>
                                <div class="hidden flex-1 flex-col gap-3 p-4 sm:flex">
                                    <div class="flex items-center justify-between">
                                        <span class="t-caption font-semibold text-teal-700">{{ $c->name }}</span>
                                        @if ($free === 0)
                                            <span class="pill bg-danger-100 text-danger-700"><span class="size-1.5 rounded-full bg-danger-700"></span>Not available</span>
                                        @elseif ($free === 1)
                                            <span class="pill bg-sand-100 text-warning-700"><span class="size-1.5 rounded-full bg-warning-700"></span>Only 1 left</span>
                                        @else
                                            <span class="pill bg-success-100 text-success-700"><span class="size-1.5 rounded-full bg-success-700"></span>Available</span>
                                        @endif
                                    </div>
                                    <div>
                                        <h3 class="font-display text-[18px] leading-6 font-bold">{{ $c->displayTitle() }}</h3>
                                        <p class="t-small text-ink-500">{{ $c->displaySubtitle() }}</p>
                                    </div>
                                    <ul class="flex flex-wrap gap-3 t-caption font-semibold">
                                        <li class="flex items-center gap-1"><x-site.icon name="users" class="size-4 text-teal-600" />{{ $c->seats }} seats</li>
                                        <li class="flex items-center gap-1"><x-site.icon name="luggage" class="size-4 text-teal-600" />{{ $c->bags }} {{ str('bag')->plural($c->bags) }}</li>
                                        <li class="flex items-center gap-1"><x-site.icon name="transmission" class="size-4 text-teal-600" />{{ $c->transmission === 'Automatic' ? 'Auto' : $c->transmission }}</li>
                                    </ul>
                                    <div class="h-px bg-ink-200"></div>
                                    @if ($free > 0)
                                        <div class="mt-auto flex items-end justify-between gap-2">
                                            <div>
                                                <p class="flex items-baseline gap-1"><span class="t-price">{{ Money::format($c->daily_rate_cents, short: true) }}</span><span class="t-small text-ink-500">/day</span></p>
                                                <p class="t-caption text-ink-500">Est. {{ Money::format($row['total'], short: true) }} total · {{ $row['days'] }} {{ str('day')->plural($row['days']) }}</p>
                                            </div>
                                        </div>
                                    @else
                                        <div class="mt-auto flex items-end justify-between gap-2">
                                            <div>
                                                <p class="t-label text-danger-700">Booked for these dates</p>
                                                <p class="t-caption text-ink-500">{{ $row['next'] ? 'Next available: '.$row['next']->format('M j') : 'No openings in the next two weeks' }}</p>
                                            </div>
                                            @if ($row['next'])
                                                <button type="button" wire:click="moveTo('{{ $row['next']->toDateString() }}')" class="btn-link text-[15px] text-teal-700">Change dates</button>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                                @if ($free > 0)
                                    <button type="button" wire:click="select({{ $c->id }})" wire:loading.attr="disabled" wire:target="select({{ $c->id }})" data-test="select-{{ $c->slug }}"
                                            class="grid shrink-0 place-items-center text-navy-900 after:absolute after:inset-0 after:content-[''] sm:absolute sm:right-4 sm:bottom-4 sm:h-11 sm:rounded-full sm:bg-teal-600 sm:px-5 sm:font-display sm:text-[16px] sm:font-bold sm:text-white sm:after:hidden sm:hover:bg-teal-700">
                                        <x-site.icon name="chevron-right" class="size-5 sm:hidden" /><span class="hidden sm:inline">Select</span><span class="sr-only"> {{ $c->name }}</span>
                                    </button>
                                @endif
                            </article>
                        @empty
                            <div class="rounded-2xl border border-ink-200 bg-white p-8 text-center sm:col-span-2 xl:col-span-3">
                                <p class="t-h4">No vehicles match those filters.</p>
                                <button type="button" wire:click="clearFilters" class="mt-3 btn-link">Clear filters</button>
                            </div>
                        @endforelse
                    </div>
                    <p class="mt-5 flex gap-3 rounded-2xl border border-ink-200 bg-white p-4 t-small text-ink-500">
                        <x-site.icon name="info" class="mt-0.5 text-teal-600" />
                        Availability accounts for existing bookings, cleaning turnaround and maintenance blocks. @php $holdMinutes = app(\App\Domain\Settings\Policy::class)->value('system.checkout_hold_minutes'); @endphp
                        Selecting a vehicle holds it{{ is_numeric($holdMinutes) ? ' for '.(int) $holdMinutes.' minutes' : '' }} while you finish booking.
                    </p>
                @endif
            </div>
        </div>
    </section>
</div>
