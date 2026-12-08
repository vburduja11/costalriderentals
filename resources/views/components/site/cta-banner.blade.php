@php $site = config('site'); @endphp
{{-- Figma "CTA Banner" (19:192). Primary → available vehicles, secondary → phone. --}}
<div class="px-6 pt-2 pb-9 lg:p-0">
<section class="relative isolate overflow-hidden rounded-[24px] bg-[linear-gradient(163deg,#0e2a52_14%,#071c3d_86%)] px-[22px] py-[26px] text-center lg:rounded-none lg:px-5 lg:py-16" aria-labelledby="cta-title">
    <img src="{{ asset('images/site/cta-glow-1.svg') }}" alt="" aria-hidden="true" class="glow-drift absolute top-[-260px] left-[-160px] -z-10 size-[720px] max-w-none">
    <img src="{{ asset('images/site/cta-glow-2.svg') }}" alt="" aria-hidden="true" class="glow-drift-alt absolute top-[120px] right-[-240px] -z-10 size-[720px] max-w-none">
    <img src="{{ asset('images/site/cta-waves.svg') }}" alt="" aria-hidden="true" class="absolute top-[-40px] right-0 -z-10 hidden size-[360px] lg:block">
    {{-- A car cruises along the bottom edge of the banner, on a dashed road line. --}}
    <div aria-hidden="true" class="pointer-events-none absolute inset-x-0 bottom-0 -z-10 hidden h-12 lg:block">
        <div class="absolute inset-x-0 bottom-[12px] h-0.5 bg-[linear-gradient(90deg,rgb(255_255_255/0.18)_0_14px,transparent_14px_28px)] bg-[length:28px_2px]"></div>
        <x-site.road-car class="cta-cruise" tone="aqua" />
    </div>
    <div class="mx-auto flex max-w-[760px] flex-col items-center gap-3 lg:gap-4" data-reveal>
        <p class="hidden items-center gap-2 t-eyebrow text-sand-400 lg:flex"><span class="h-0.5 w-6 bg-sand-400" aria-hidden="true"></span>Book your coastal ride</p>
        <h2 id="cta-title" class="font-display text-[26px] leading-[30px] font-extrabold text-white lg:text-[40px] lg:leading-[48px] lg:tracking-[-1px]">Ready to Drive the Coast Your Way?</h2>
        <p class="max-w-[560px] t-small text-ink-300 lg:t-body">Your next Emerald Coast adventure is just a reservation away.</p>
        <div class="mt-1 flex w-full flex-col gap-3 sm:w-auto sm:flex-row lg:mt-2 lg:gap-4">
            <a href="{{ route('book') }}" class="btn-aqua btn-drive">Browse Available Vehicles <x-site.icon name="arrow-right" /></a>
            <a href="tel:{{ $site['phone_e164'] }}" class="btn-ghost-light"><x-site.icon name="phone" />Call or Text {{ $site['phone'] }}</a>
        </div>
    </div>
</section>
</div>
