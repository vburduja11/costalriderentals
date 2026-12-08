@php
    $site = config('site');
    $address = "{$site['address_line1']}, {$site['address_city']}, {$site['address_region']} {$site['address_zip']}";
    $maps = 'https://www.google.com/maps/search/?api=1&query='.urlencode($address);
@endphp
<x-site.layout title="About us" description="Coastal Ride Rentals is a local car rental company in Fort Walton Beach serving Destin and the Emerald Coast.">
    <x-site.page-hero crumb="About Us" eyebrow="About Coastal Ride Rentals" title="Your Local Rental Team on the Emerald Coast"
        intro="We rent clean, reliable cars, SUVs, minivans, Jeeps and convertibles from our office in Fort Walton Beach, for visitors and locals alike." />

    {{-- Our story --}}
    <section class="bg-white py-12 lg:py-[112px]" aria-labelledby="story-title">
        <div class="site-container grid items-center gap-10 lg:grid-cols-[1fr_1.05fr] lg:gap-20">
            <div class="relative">
                <div class="absolute -right-4 -bottom-4 hidden size-40 rounded-[32px] bg-aqua-100 lg:block" aria-hidden="true"></div>
                <div class="relative aspect-[4/3] overflow-hidden rounded-[28px] shadow-card-hover lg:aspect-[5/6]">
                    <img src="{{ asset('images/site/emerald-coast-1024.webp') }}" srcset="{{ asset('images/site/emerald-coast-600.webp') }} 600w, {{ asset('images/site/emerald-coast-1024.webp') }} 1024w"
                         sizes="(min-width: 1024px) 560px, 100vw" alt="A car on the coastal road past dunes and emerald water" class="size-full object-cover">
                </div>
                <div class="absolute bottom-5 left-5 flex items-center gap-3 rounded-2xl bg-white px-4 py-3 shadow-card">
                    <span class="grid size-10 place-items-center rounded-xl bg-aqua-100 text-teal-600"><x-site.icon name="pin" /></span>
                    <span><span class="block t-label">{{ $site['address_line1'] }}</span><span class="block t-caption text-ink-500">{{ $site['address_city'] }}, {{ $site['address_region'] }}</span></span>
                </div>
            </div>
            <div class="flex flex-col items-start gap-5">
                <x-site.eyebrow>Our story</x-site.eyebrow>
                <h2 id="story-title" class="t-h2">Renting a Car Should Be the Easy Part of Your Trip</h2>
                <x-site.sample-badge label="Sample copy — to be confirmed" />
                <p class="t-body lg:t-body-lg text-ink-500">Coastal Ride Rentals started with a simple idea: visitors to the Emerald Coast deserve a rental that is as relaxed as the beach. No long airport counters, no surprises at pickup, just a friendly local team and a clean car ready when you are.</p>
                <p class="t-body text-ink-500">We are based on Beal Parkway in Fort Walton Beach, a short drive from Okaloosa Island and Destin. Whether you are here for a family vacation, a work trip or a weekend away, we will help you choose the right vehicle and get you on the road.</p>
                <div class="mt-2 grid w-full grid-cols-1 gap-3 sm:grid-cols-3">
                    @foreach ([['home', 'Locally run'], ['car', count($classes).' vehicle types'], ['chat', 'Call or text us']] as [$icon, $label])
                        <div class="flex items-center gap-3 rounded-2xl border border-ink-200 bg-ink-50 px-4 py-3">
                            <x-site.icon :name="$icon" class="text-teal-600" /><span class="t-label">{{ $label }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    {{-- What you can count on --}}
    <section class="bg-ink-50 py-12 lg:py-[112px]" aria-labelledby="promise-title">
        <div class="site-container flex flex-col gap-10 lg:gap-14">
            <div class="flex max-w-[680px] flex-col gap-4">
                <x-site.eyebrow>What you can count on</x-site.eyebrow>
                <h2 id="promise-title" class="t-h2">How We Rent</h2>
                <p class="t-body lg:t-body-lg text-ink-500">The same simple approach for every booking, from a weekend convertible to a week in a minivan.</p>
            </div>
            <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 lg:gap-6">
                @foreach ([
                    ['dollar', 'Clear pricing', 'Your total, taxes and fees are shown before you pay. The security deposit is always listed separately.'],
                    ['sparkles', 'Clean, checked cars', 'Every vehicle is inspected and cleaned between rentals, so it is ready for the coast.'],
                    ['lock', 'Secure booking', 'Pay online through Stripe. Driver’s licenses are stored privately and checked by our staff.'],
                    ['users', 'Real local people', "Questions before or during your trip? Call or text {$site['phone']} and talk to our team."],
                ] as [$icon, $title, $text])
                    <li class="group flex flex-col gap-4 rounded-[20px] border border-ink-200 bg-white p-6 transition hover:-translate-y-0.5 hover:shadow-card-hover">
                        <span class="grid size-12 place-items-center rounded-2xl bg-navy-900 text-aqua-400 transition group-hover:bg-teal-600 group-hover:text-white"><x-site.icon :name="$icon" class="size-6" /></span>
                        <h3 class="t-h4">{{ $title }}</h3>
                        <p class="t-small text-ink-500">{{ $text }}</p>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- The fleet at a glance --}}
    @if ($classes->isNotEmpty())
        <section class="bg-white py-12 lg:py-[112px]" aria-labelledby="fleet-title">
            <div class="site-container flex flex-col gap-10">
                <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
                    <div class="flex max-w-[620px] flex-col gap-4">
                        <x-site.eyebrow>Our fleet</x-site.eyebrow>
                        <h2 id="fleet-title" class="t-h2">A Vehicle for Every Coastal Plan</h2>
                    </div>
                    <a href="{{ route('cars.index') }}" class="btn-outline self-start lg:self-auto">See all vehicles <x-site.icon name="arrow-right" /></a>
                </div>
                <ul class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
                    @foreach ($classes as $c)
                        <li>
                            <a href="{{ route('cars.show', $c->slug) }}" class="group flex h-full flex-col overflow-hidden rounded-[20px] border border-ink-200 bg-white transition hover:border-teal-600 hover:shadow-card">
                                <span class="aspect-[4/3] overflow-hidden bg-ink-50">
                                    @if ($photo = $c->photoUrl())<img src="{{ $photo }}" alt="" loading="lazy" class="size-full object-cover transition duration-300 group-hover:scale-105">@endif
                                </span>
                                <span class="flex flex-col gap-0.5 p-4">
                                    <span class="t-label">{{ $c->name }}</span>
                                    <span class="t-caption text-ink-500">{{ $c->displayTitle() }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- Where we are --}}
    <section class="px-4 pb-12 lg:px-0 lg:pb-[112px]" aria-labelledby="where-title">
        <div class="site-container grid overflow-hidden rounded-[28px] bg-aqua-100 lg:grid-cols-2">
            <div class="flex flex-col items-start gap-5 p-7 lg:p-14">
                <x-site.eyebrow>Where we are</x-site.eyebrow>
                <h2 id="where-title" class="t-h2">Serving the Emerald Coast</h2>
                <p class="t-body lg:t-body-lg text-ink-500">Pick up from our Fort Walton Beach office. We serve visitors and locals across the area.</p>
                <ul class="flex flex-wrap gap-2">
                    @foreach ($site['service_area'] as $area)
                        <li class="rounded-full bg-white px-4 py-2 t-label text-navy-900 shadow-card">{{ $area }}</li>
                    @endforeach
                </ul>
                <div class="flex flex-wrap gap-3 pt-2">
                    <a href="{{ $maps }}" target="_blank" rel="noopener" class="btn-primary"><x-site.icon name="pin" />Get directions</a>
                    <a href="{{ route('contact') }}" class="btn-outline">Contact us</a>
                </div>
            </div>
            <a href="{{ $maps }}" target="_blank" rel="noopener" class="relative grid min-h-[260px] place-items-center bg-[radial-gradient(circle_at_30%_20%,#c9f1f4,transparent_55%),linear-gradient(135deg,#7fd8e2,#1a8c95)]">
                <span class="absolute inset-0 bg-[linear-gradient(90deg,rgba(255,255,255,.18)_1px,transparent_1px),linear-gradient(rgba(255,255,255,.18)_1px,transparent_1px)] bg-[size:44px_44px]" aria-hidden="true"></span>
                <span class="relative flex flex-col items-center gap-3 text-center">
                    <span class="sr-only">Open in Maps:</span>
                    <span class="grid size-16 place-items-center rounded-full bg-navy-900 text-white shadow-card-hover ring-8 ring-white/40"><x-site.icon name="pin" class="size-7" /></span>
                    <span class="rounded-2xl bg-white px-5 py-3 shadow-card"><span class="block t-label">{{ $site['name'] }}</span><span class="block t-caption text-ink-500">{{ $address }}</span></span>
                </span>
            </a>
        </div>
    </section>

    <x-site.cta-banner />
</x-site.layout>
