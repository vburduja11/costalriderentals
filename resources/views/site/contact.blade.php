@php
    $site = config('site');
    $address = "{$site['address_line1']}, {$site['address_city']}, {$site['address_region']} {$site['address_zip']}";
    $maps = 'https://www.google.com/maps/search/?api=1&query='.urlencode($address);
@endphp
<x-site.layout title="Contact us" description="Call, text, visit or message Coastal Ride Rentals in Fort Walton Beach, Florida.">
    <x-site.page-hero crumb="Contact" eyebrow="Get in touch" title="We’re Here to Help"
        intro="Questions about a booking, a vehicle or your trip? Call or text our local team, visit the office, or send us a message." class="pb-10 lg:pb-16" />

    {{-- Ways to reach us --}}
    <section class="relative z-10 -mt-8 lg:-mt-14" aria-label="Ways to reach us">
        <div class="site-container grid gap-4 md:grid-cols-3 lg:gap-6">
            @foreach ([
                ['phone', 'Call or text', $site['phone'], 'Fastest for same-day questions', 'tel:'.$site['phone_e164'], 'Call now'],
                ['pin', 'Visit the office', $site['address_line1'], "{$site['address_city']}, {$site['address_region']} {$site['address_zip']}", $maps, 'Get directions'],
                ['mail', 'Send a message', 'Use the form below', 'We reply by email', '#message', 'Write to us'],
            ] as [$icon, $title, $main, $sub, $href, $cta])
                <a href="{{ $href }}" @if(str_starts_with($href, 'http')) target="_blank" rel="noopener" @endif
                   class="group flex flex-col gap-4 rounded-[20px] border border-ink-200 bg-white p-6 shadow-card transition hover:-translate-y-0.5 hover:border-teal-600 hover:shadow-card-hover">
                    <span class="grid size-12 place-items-center rounded-2xl bg-aqua-100 text-teal-600 transition group-hover:bg-teal-600 group-hover:text-white"><x-site.icon :name="$icon" class="size-6" /></span>
                    <span>
                        <span class="block t-eyebrow text-ink-500">{{ $title }}</span>
                        <span class="mt-1.5 block t-h4">{{ $main }}</span>
                        <span class="block t-small text-ink-500">{{ $sub }}</span>
                    </span>
                    <span class="mt-auto inline-flex items-center gap-2 t-label text-teal-700">{{ $cta }} <x-site.icon name="arrow-right" class="size-4 transition group-hover:translate-x-0.5" /></span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="bg-white py-12 lg:py-[96px]">
        <div class="site-container grid gap-8 lg:grid-cols-[1.4fr_1fr] lg:gap-12">
            {{-- Form --}}
            <div id="message" class="scroll-mt-28 rounded-[24px] border border-ink-200 bg-white p-6 shadow-card lg:p-10">
                <x-site.eyebrow>Send a message</x-site.eyebrow>
                <h2 class="mt-3 t-h2">How Can We Help?</h2>
                <p class="mt-2 mb-8 t-body text-ink-500">Tell us a little about your trip and we’ll get back to you.</p>
                <livewire:site.contact-form />
            </div>

            <div class="flex flex-col gap-6">
                {{-- Hours --}}
                <div class="rounded-[24px] bg-navy-900 p-6 text-white lg:p-8" data-test="hours">
                    <div class="flex items-center justify-between gap-3">
                        <h2 class="flex items-center gap-3 t-h3"><x-site.icon name="clock" class="text-aqua-400" />Pickup &amp; return hours</h2>
                    </div>
                    <dl class="mt-5 divide-y divide-white/10">
                        @foreach ($week as $d)
                            <div @class(['flex items-center justify-between py-2.5 t-small', 'font-semibold text-aqua-400' => $d['today'], 'text-ink-300' => ! $d['today']])>
                                <dt>{{ $d['day'] }}@if($d['today']) <span class="ml-1 rounded-full bg-aqua-400/15 px-2 py-0.5 t-caption">Today</span>@endif</dt>
                                <dd @class(['text-white' => ! $d['today'] && $d['text'] !== 'Closed'])>{{ $d['text'] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($hoursStatus && ! $hoursStatus->isApproved())
                        <x-site.policy-label :status="$hoursStatus" class="mt-4" />
                    @endif
                    <p class="mt-4 t-caption text-ink-300">Central Time.</p>
                </div>

                {{-- Map --}}
                <a href="{{ $maps }}" target="_blank" rel="noopener" class="group relative grid min-h-[240px] flex-1 place-items-center overflow-hidden rounded-[24px] bg-[radial-gradient(circle_at_30%_20%,#c9f1f4,transparent_55%),linear-gradient(135deg,#7fd8e2,#1a8c95)]" aria-label="Open our office in Maps">
                    <span class="absolute inset-0 bg-[linear-gradient(90deg,rgba(255,255,255,.18)_1px,transparent_1px),linear-gradient(rgba(255,255,255,.18)_1px,transparent_1px)] bg-[size:44px_44px]" aria-hidden="true"></span>
                    <span class="relative flex flex-col items-center gap-3 text-center">
                        <span class="grid size-16 place-items-center rounded-full bg-navy-900 text-white shadow-card-hover ring-8 ring-white/40 transition group-hover:scale-105"><x-site.icon name="pin" class="size-7" /></span>
                        <span class="rounded-2xl bg-white px-5 py-3 shadow-card"><span class="block t-label">{{ $site['name'] }}</span><span class="block t-caption text-ink-500">{{ $address }}</span></span>
                        <span class="t-label text-white">Open in Maps</span>
                    </span>
                </a>

                <a href="{{ route('faq') }}" class="flex items-center gap-4 rounded-[20px] border border-ink-200 bg-ink-50 p-5 transition hover:border-teal-600">
                    <span class="grid size-11 place-items-center rounded-xl bg-white text-teal-600"><x-site.icon name="info" /></span>
                    <span class="flex-1"><span class="block t-label">Quick answers</span><span class="block t-small text-ink-500">Age, deposit, fuel, pickup and more</span></span>
                    <x-site.icon name="arrow-right" class="text-teal-600" />
                </a>
            </div>
        </div>
    </section>
</x-site.layout>
