@php $site = config('site'); @endphp
<x-site.layout :hero="true">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode($structuredData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    </x-slot:head>

    @include('site.home.hero')

    {{-- 02 · Fleet --}}
    <section id="fleet" class="bg-ink-50 py-9 lg:py-[112px]" x-data="{ type: 'all' }" aria-labelledby="fleet-title">
        <div class="site-container">
            <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div class="flex max-w-[640px] flex-col gap-4">
                    <x-site.eyebrow>Explore our fleet</x-site.eyebrow>
                    <div class="flex items-start justify-between gap-4">
                        <h2 id="fleet-title" class="t-h2 max-w-[280px] lg:max-w-none">Find Your Perfect Coastal Ride</h2>
                        <a href="{{ route('cars.index') }}" class="mt-2 flex shrink-0 items-center gap-1 t-label text-teal-700 lg:hidden">See all <x-site.icon name="chevron-right" class="size-4" /></a>
                    </div>
                    <p class="t-small text-ink-500 lg:hidden">Explore a rental that fits your Emerald Coast plans.</p>
                    <p class="hidden t-body-lg text-ink-500 lg:block">From comfortable family vehicles to stylish rides for your Emerald Coast getaway, explore a rental that fits your plans.</p>
                </div>
                <div class="-mx-5 flex gap-2 overflow-x-auto px-5 pb-1 sm:mx-0 sm:flex-wrap sm:px-0 xl:shrink-0 xl:flex-nowrap" role="group" aria-label="Filter by vehicle type">
                    <button type="button" class="chip shrink-0" :aria-pressed="(type === 'all').toString()" @click="type = 'all'">All</button>
                    @foreach ($classes as $c)
                        <button type="button" class="chip shrink-0" :aria-pressed="(type === '{{ $c->slug }}').toString()" @click="type = '{{ $c->slug }}'">{{ $c->name }}</button>
                    @endforeach
                </div>
            </div>
            <div class="-mx-5 mt-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-5 pb-2 [scrollbar-width:none] sm:mx-0 sm:mt-12 sm:grid sm:grid-cols-2 sm:gap-x-6 sm:gap-y-8 sm:overflow-visible sm:px-0 lg:grid-cols-3">
                @forelse ($classes as $c)
                    <x-site.vehicle-card :vehicle="$c" x-show="type === 'all' || type === '{{ $c->slug }}'" class="w-[260px] shrink-0 snap-start sm:w-auto" />
                @empty
                    <p class="t-body text-ink-500 sm:col-span-3">Our fleet is being updated. Call or text {{ $site['phone'] }} to reserve.</p>
                @endforelse
            </div>
            <div class="mt-12 hidden flex-col items-center gap-4 text-center sm:flex">
                <a href="{{ route('cars.index') }}" class="btn-outline">Explore All Vehicles <x-site.icon name="arrow-right" /></a>
                @if (config('site.show_sample_badges'))
                    <p class="t-caption text-ink-500">Sample vehicles, photos and rates shown for design only. Live inventory and pricing will load from the rental system.</p>
                @endif
            </div>
        </div>
    </section>

    {{-- 03 · Emerald Coast — phone image card (Figma 43:2022) --}}
    <section class="px-6 py-9 lg:hidden" aria-label="The Emerald Coast">
        <div class="relative isolate overflow-hidden rounded-[20px] px-5 pt-24 pb-5 text-white">
            <img src="{{ asset('images/site/emerald-coast-600.webp') }}" alt="" class="absolute inset-0 -z-10 size-full object-cover" loading="lazy">
            <div class="absolute inset-0 -z-10 bg-gradient-to-b from-navy-900/10 via-navy-900/65 to-navy-900/90"></div>
            <p class="t-eyebrow text-aqua-400">Explore the Emerald Coast</p>
            <p class="mt-2 font-display text-[22px] leading-7 font-extrabold">Your Emerald Coast Adventure Starts Here</p>
            <p class="mt-2 t-small text-white/90">Convenient rentals for visitors and locals across Fort Walton Beach and Destin.</p>
            <a href="{{ route('cars.index') }}" class="btn-aqua mt-4 h-12">Explore Our Fleet <x-site.icon name="arrow-right" /></a>
        </div>
    </section>

    {{-- 03 · Emerald Coast --}}
    <section id="about" class="relative hidden overflow-hidden bg-white py-[72px] lg:block lg:py-[120px]" aria-labelledby="about-title">
        <div class="site-container relative flex flex-col gap-12 lg:flex-row lg:items-center lg:gap-24">
            <div class="absolute top-[-32px] left-[-32px] hidden size-40 rounded-[32px] bg-sand-400/20 lg:block" aria-hidden="true"></div>
            <div class="relative aspect-[584/680] w-full overflow-hidden rounded-[28px] shadow-card-hover lg:w-[584px] lg:shrink-0">
                <img src="{{ asset('images/site/emerald-coast-1024.webp') }}" srcset="{{ asset('images/site/emerald-coast-600.webp') }} 600w, {{ asset('images/site/emerald-coast-1024.webp') }} 1024w" sizes="(min-width: 1024px) 584px, 100vw"
                     alt="An SUV driving the coastal road past dunes and emerald water at sunset" loading="lazy" class="size-full object-cover">
                <p class="absolute bottom-6 left-6 flex items-center gap-2 rounded-full bg-white py-3 pr-[18px] pl-4 t-label shadow-card">
                    <x-site.icon name="pin" class="size-[18px] text-teal-600" />{{ implode(' · ', $site['service_area']) }}
                </p>
            </div>
            <div class="flex flex-1 flex-col items-start gap-6">
                <x-site.eyebrow>Explore the Emerald Coast</x-site.eyebrow>
                <h2 id="about-title" class="t-h2">Your Emerald Coast Adventure Starts Here</h2>
                <p class="t-body-lg text-ink-500">Sugar-white sand, emerald water and easy coastal drives. Coastal Ride Rentals helps visitors and local customers get around Fort Walton Beach, Destin and the surrounding area with straightforward, convenient vehicle rentals.</p>
                <ul class="flex w-full flex-col gap-4">
                    @foreach ([['pin', 'Local to Fort Walton Beach', "Our rental office is at {$site['address_line1']}."], ['car', 'Vehicles for every plan', 'Beach days, family visits, business trips or a weekend on the coast.'], ['phone', 'Talk to a real person', "Call or text {$site['phone']} with questions about your rental."]] as [$icon, $title, $text])
                        <li class="flex gap-4">
                            <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-aqua-100 text-teal-600"><x-site.icon :name="$icon" class="size-[22px]" /></span>
                            <span><span class="block t-h4">{{ $title }}</span><span class="block t-small text-ink-500">{{ $text }}</span></span>
                        </li>
                    @endforeach
                </ul>
                <div class="flex flex-wrap items-center gap-5 pt-2">
                    <a href="{{ route('cars.index') }}" class="btn-primary">Explore Our Fleet <x-site.icon name="arrow-right" /></a>
                    <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($site['address_line1'].', '.$site['address_city'].', '.$site['address_region'].' '.$site['address_zip']) }}" target="_blank" rel="noopener" class="btn-link">Get directions</a>
                </div>
            </div>
        </div>
    </section>

    {{-- 04 · How it works --}}
    <section class="bg-ink-50 py-9 lg:pt-[112px] lg:pb-[120px]" aria-labelledby="how-title">
        <div class="site-container flex flex-col gap-4 lg:items-center lg:gap-16">
            <div class="flex flex-col gap-4 lg:items-center lg:text-center">
                <x-site.eyebrow>How it works</x-site.eyebrow>
                <h2 id="how-title" class="t-h2">Renting Made Simple</h2>
                <p class="hidden max-w-[640px] t-body-lg text-ink-500 lg:block">Three easy steps from browsing to the open coastal road.</p>
            </div>
            <ol class="relative grid w-full grid-cols-3 gap-2 lg:gap-[84px]">
                <img src="{{ asset('images/site/dashed-connector.svg') }}" alt="" aria-hidden="true" class="absolute top-[43px] left-[15%] hidden h-0.5 w-[70%] lg:block">
                @foreach ([['car', 'Choose Your Ride', 'Browse available vehicles and pick the one that fits your trip.'], ['calendar', 'Reserve Your Dates', 'Select your pickup and return dates and reserve online in minutes.'], ['key', 'Hit the Road', 'Complete the pickup process, grab your keys and enjoy the coast.']] as $i => [$icon, $title, $text])
                    <li class="relative flex flex-col items-center gap-2 rounded-2xl border border-ink-200 bg-white px-2 py-4 text-center lg:gap-4 lg:border-0 lg:bg-transparent lg:p-0">
                        <span class="relative grid size-11 place-items-center rounded-full bg-aqua-100 text-teal-600 lg:size-[88px] lg:border-2 lg:border-aqua-400 lg:bg-white lg:text-navy-900 lg:shadow-[0_12px_16px_rgba(7,28,61,0.07),0_2px_3px_rgba(7,28,61,0.06)]">
                            <x-site.icon :name="$icon" class="size-[22px] lg:size-9 {{ $i === 0 ? '' : 'lg:text-teal-600' }}" />
                            <span class="absolute -top-1.5 left-[58px] hidden size-8 place-items-center rounded-full bg-navy-900 t-label text-white lg:grid">{{ $i + 1 }}</span>
                        </span>
                        <span class="t-caption text-teal-700 lg:hidden">Step {{ $i + 1 }}</span>
                        <h3 class="text-[14px] leading-5 font-bold font-display lg:t-h3">{{ $title }}</h3>
                        <p class="hidden max-w-[360px] t-body text-ink-500 lg:block">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- 05 · Why choose. Copy must stay within confirmed services (Figma note). --}}
    <section class="bg-white py-9 lg:py-[120px]" aria-labelledby="why-title">
        <div class="site-container">
            <div class="flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                <div class="flex flex-col gap-4">
                    <x-site.eyebrow>Why Coastal Ride Rentals</x-site.eyebrow>
                    <h2 id="why-title" class="t-h2">Local Service. Coastal Freedom.</h2>
                </div>
                <p class="hidden t-body-lg text-ink-500 lg:block lg:w-[460px]">A local rental company that knows the Emerald Coast — and keeps renting simple, friendly and straightforward.</p>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-3 lg:mt-14 lg:grid-cols-4 lg:gap-8">
                @foreach ([['key', 'Convenient Pickup Options', 'Pick up from our Fort Walton Beach location on Beal Parkway. Ask us about the pickup arrangement that works for your trip.', 'Fort Walton Beach location'], ['shield', 'Clean & Reliable Vehicles', 'Each vehicle is inspected and cleaned between rentals, so you can start your trip with confidence.', 'Inspected between rentals'], ['pin', 'Serving the Emerald Coast', 'Rentals for visitors and locals across Fort Walton Beach, Destin and the surrounding areas.', 'Fort Walton Beach & Destin'], ['chat', 'Friendly Local Assistance', "Questions before or during your rental? Call or text our local team at {$site['phone']}.", 'Call or text our team']] as [$icon, $title, $text, $short])
                    <div class="flex flex-col gap-3 rounded-2xl border border-ink-200 bg-ink-50 p-4 lg:gap-4 lg:rounded-[20px] lg:bg-white lg:px-7 lg:py-8 lg:shadow-[0_12px_16px_rgba(7,28,61,0.07),0_2px_3px_rgba(7,28,61,0.06)]">
                        <span class="grid size-10 place-items-center rounded-xl bg-aqua-100 text-teal-600 lg:size-14 lg:rounded-2xl"><x-site.icon :name="$icon" class="size-5 lg:size-7" /></span>
                        <h3 class="text-[15px] leading-5 font-bold font-display lg:t-h4">{{ $title }}</h3>
                        <p class="t-caption text-ink-500 lg:hidden">{{ $short }}</p>
                        <p class="hidden t-small text-ink-500 lg:block">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 06 · Testimonials. Placeholders only: no invented names, ratings or quotes (Figma note). --}}
    <section class="bg-sand-100 py-9 lg:py-[112px]" aria-labelledby="stories-title"
             x-data="{ page: 0, pages: 1, measure() { const t = this.$refs.track; this.pages = Math.max(1, Math.round(t.scrollWidth / t.clientWidth)); }, go(p) { const t = this.$refs.track; this.page = Math.min(Math.max(p, 0), this.pages - 1); t.scrollTo({ left: this.page * t.clientWidth, behavior: 'smooth' }); } }"
             x-init="measure()" @resize.window.debounce="measure()">
        <div class="site-container">
            <div class="flex items-end justify-between gap-6">
                <div class="flex flex-col gap-4">
                    <x-site.eyebrow>Customer experience</x-site.eyebrow>
                    <h2 id="stories-title" class="t-h2">Stories From the Coast</h2>
                </div>
                <div class="hidden gap-3 lg:flex">
                    <button type="button" class="grid size-12 place-items-center rounded-full border border-ink-200 bg-white text-navy-900 disabled:bg-ink-50 disabled:text-ink-300" :disabled="page === 0" @click="go(page - 1)" aria-label="Previous stories"><x-site.icon name="chevron-left" class="size-[22px]" /></button>
                    <button type="button" class="grid size-12 place-items-center rounded-full border border-ink-200 bg-white text-navy-900 disabled:bg-ink-50 disabled:text-ink-300" :disabled="page >= pages - 1" @click="go(page + 1)" aria-label="Next stories"><x-site.icon name="chevron-right" class="size-[22px]" /></button>
                </div>
            </div>
            <div x-ref="track" class="-mx-5 mt-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-5 [scrollbar-width:none] lg:mx-0 lg:mt-12 lg:gap-6 lg:overflow-x-hidden lg:px-0" @scroll.debounce="page = Math.round($refs.track.scrollLeft / $refs.track.clientWidth)">
                @foreach ($testimonials as [$initials, $detail, $quote])
                    <figure class="flex w-[290px] shrink-0 snap-start flex-col gap-4 rounded-[20px] border border-ink-200 bg-white p-5 lg:gap-5 lg:p-8 shadow-[0_12px_16px_rgba(7,28,61,0.07),0_2px_3px_rgba(7,28,61,0.06)] lg:w-[calc((100%-48px)/3)]">
                        <div class="flex items-center justify-between">
                            <x-site.icon name="quote" class="size-8 text-teal-600" stroke="1.5" />
                            <x-site.sample-badge label="Placeholder review" />
                        </div>
                        <blockquote class="text-[17px] leading-7 text-navy-900 italic">“{{ $quote }}”</blockquote>
                        <div class="mt-auto h-px bg-ink-200"></div>
                        <figcaption class="flex items-center gap-3">
                            <span class="grid size-11 place-items-center rounded-full bg-sand-100 t-label">{{ $initials }}</span>
                            <span><span class="block t-label">Customer name</span><span class="block t-small text-ink-500">{{ $detail }}</span></span>
                        </figcaption>
                    </figure>
                @endforeach
            </div>
            <div class="mt-4 flex gap-1.5 lg:mt-12 lg:justify-center lg:gap-2" aria-hidden="true">
                <template x-for="i in pages" :key="i">
                    <span class="h-2 rounded-[4px] transition-all" :class="page === i - 1 ? 'w-7 bg-teal-600' : 'w-2 bg-ink-300'"></span>
                </template>
            </div>
        </div>
    </section>

    {{-- 07 · FAQ --}}
    <section id="faq" class="scroll-mt-20 bg-white py-9 lg:py-[120px]" aria-labelledby="faq-title">
        <div class="site-container flex flex-col gap-3 lg:flex-row lg:gap-20">
            <div class="flex flex-col items-start gap-5 lg:sticky lg:top-28 lg:w-[368px] lg:shrink-0 lg:self-start">
                <x-site.eyebrow>Good to know</x-site.eyebrow>
                <h2 id="faq-title" class="t-h2">Frequently Asked Questions</h2>
                <p class="hidden t-body-lg text-ink-500 lg:block">Still have questions? Our local team is happy to help.</p>
                <a href="tel:{{ $site['phone_e164'] }}" class="btn-outline hidden lg:inline-flex"><x-site.icon name="phone" />Call or Text {{ $site['phone'] }}</a>
                @if ($faqHasPending)
                    <p class="hidden w-full rounded-xl border border-sand-400 bg-sand-100 px-3.5 py-3 t-small text-navy-900 lg:block">Answers marked “Confirm” are still being finalised by Coastal Ride Rentals. The signed rental agreement is the binding document.</p>
                @endif
            </div>
            <div class="flex flex-1 flex-col gap-2 lg:gap-3" x-data="{ open: 0 }">
                @foreach ($faq as $i => $item)
                    <div class="rounded-2xl border bg-white transition" :class="open === {{ $i }} ? 'border-[1.5px] border-teal-600 shadow-[0_12px_16px_rgba(7,28,61,0.07),0_2px_3px_rgba(7,28,61,0.06)]' : 'border-ink-200'">
                        <h3>
                            <button type="button" id="faq-q-{{ $i }}" aria-controls="faq-a-{{ $i }}" :aria-expanded="(open === {{ $i }}).toString()" @click="open = open === {{ $i }} ? null : {{ $i }}"
                                    class="flex w-full items-center gap-4 rounded-2xl py-3.5 pr-4 pl-4 text-left lg:py-[22px] lg:pr-6 lg:pl-7">
                                <span class="flex-1 text-[15px] leading-[22px] font-bold font-display lg:t-h4">{{ $item['question'] }}</span>
                                <span class="grid size-10 shrink-0 place-items-center rounded-full transition" :class="open === {{ $i }} ? 'bg-teal-600 text-white' : 'bg-aqua-100 text-teal-600'">
                                    <x-site.icon name="plus" x-show="open !== {{ $i }}" /><x-site.icon name="minus" x-show="open === {{ $i }}" x-cloak />
                                </span>
                            </button>
                        </h3>
                        <div id="faq-a-{{ $i }}" role="region" aria-labelledby="faq-q-{{ $i }}" x-show="open === {{ $i }}" x-collapse @if($i !== 0) x-cloak @endif class="-mt-1 pr-4 pb-4 pl-4 lg:-mt-2 lg:pr-6 lg:pb-[22px] lg:pl-7">
                            <p class="max-w-[680px] t-small text-ink-500 lg:t-body">{{ $item['answer'] }}</p>
                            @if ($item['status'])<x-site.policy-label :status="$item['status']" class="mt-3" />@endif
                        </div>
                    </div>
                @endforeach
                <p class="mt-2 t-small text-ink-500 lg:hidden">More questions? <a href="tel:{{ $site['phone_e164'] }}" class="t-label text-teal-700">Call or text {{ $site['phone'] }}</a></p>
            </div>
        </div>
    </section>

    <x-site.cta-banner />
</x-site.layout>
