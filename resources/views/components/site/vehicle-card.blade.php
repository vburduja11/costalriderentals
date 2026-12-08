@props(['vehicle', 'eager' => false])
@php
    /** @var \App\Models\VehicleClass $vehicle */
    $photo = $vehicle->photoUrl();
    $year = $vehicle->showcase?->year;
@endphp
{{-- Figma "Vehicle Card" (8:156) from sm up; "Vehicle Card / Compact" (42:1824) on phones. Hover: aqua border + raised shadow. --}}
<article {{ $attributes->merge(['class' => 'vehicle-card group relative flex flex-col overflow-hidden rounded-[18px] border border-ink-200 bg-white shadow-card transition hover:border-aqua-400 hover:shadow-card-hover focus-within:border-aqua-400 sm:rounded-[20px]']) }}>
    <div class="relative h-[150px] overflow-hidden bg-aqua-100 sm:h-auto sm:aspect-[400/248]">
        @if ($photo)
            <img src="{{ $photo }}" alt="{{ $vehicle->displayTitle() }} — {{ $vehicle->name }}" class="size-full object-cover" @unless($eager) loading="lazy" @endunless decoding="async">
        @else
            <div class="grid size-full place-items-center text-teal-600"><x-site.icon name="car" class="size-16" stroke="1.25" /></div>
        @endif
        <x-site.sample-badge class="absolute top-2.5 left-2.5 sm:top-4 sm:left-4" />
    </div>
    <div class="flex flex-1 flex-col gap-2 px-3.5 pt-3 pb-3.5 sm:gap-[18px] sm:px-6 sm:pt-[22px] sm:pb-6">
        {{-- Phones --}}
        <div class="flex flex-col gap-2 sm:hidden">
            <p class="t-caption text-teal-600">{{ $vehicle->name }} · or similar</p>
            <h3 class="t-h4 text-navy-900">{{ $vehicle->displayTitle() }}@if ($year) {{ $year }}@endif</h3>
            <ul class="flex items-center gap-3 t-caption text-navy-900">
                <li class="flex items-center gap-1"><x-site.icon name="users" class="size-[15px] text-teal-600" />{{ $vehicle->seats }}<span class="sr-only"> seats</span></li>
                <li class="flex items-center gap-1"><x-site.icon name="luggage" class="size-[15px] text-teal-600" />{{ $vehicle->bags }}<span class="sr-only"> {{ str('bag')->plural($vehicle->bags) }}</span></li>
                <li class="flex items-center gap-1"><x-site.icon name="transmission" class="size-[15px] text-teal-600" />{{ str_replace('Automatic', 'Auto', $vehicle->transmission) }}</li>
            </ul>
        </div>
        {{-- Tablet and desktop --}}
        <div class="hidden flex-col items-start gap-1.5 sm:flex">
            <span class="pill bg-aqua-100 text-teal-700">{{ $vehicle->name }}</span>
            <h3 class="t-h3 text-navy-900">{{ $vehicle->displayTitle() }}</h3>
            <p class="t-small text-ink-500">{{ $vehicle->displaySubtitle() }}</p>
        </div>
        <ul class="hidden flex-wrap gap-5 t-label text-navy-900 sm:flex">
            <li class="flex items-center gap-1.5"><x-site.icon name="users" class="size-[18px] text-teal-600" />{{ $vehicle->seats }} seats</li>
            <li class="flex items-center gap-1.5"><x-site.icon name="luggage" class="size-[18px] text-teal-600" />{{ $vehicle->bags }} {{ str('bag')->plural($vehicle->bags) }}</li>
            <li class="flex items-center gap-1.5"><x-site.icon name="transmission" class="size-[18px] text-teal-600" />{{ $vehicle->transmission }}</li>
        </ul>
        <div class="hidden h-px bg-ink-200 sm:block"></div>
        <div class="mt-auto flex items-center justify-between pt-1 sm:pt-0">
            <p class="flex items-baseline gap-0.5 sm:gap-1"><span class="font-display text-[22px] leading-[30px] font-bold tracking-[-0.25px] text-navy-900 sm:t-price">{{ \App\Support\Money::format($vehicle->daily_rate_cents, short: true) }}</span><span class="t-caption text-ink-500 sm:t-small">/day</span></p>
            <a href="{{ route('book', ['class' => $vehicle->slug]) }}" class="inline-flex h-10 items-center gap-1.5 rounded-full bg-teal-600 pr-3 pl-3.5 text-[14px] leading-5 font-semibold text-white hover:bg-teal-700 sm:hidden">Book<span class="sr-only"> {{ $vehicle->name }}</span><x-site.icon name="arrow-right" class="size-4" /></a>
            <a href="{{ route('cars.show', $vehicle->slug) }}" class="btn-link hidden sm:inline-flex">View Details <x-site.icon name="arrow-right" /><span class="sr-only"> for {{ $vehicle->name }}</span></a>
        </div>
        <a href="{{ route('book', ['class' => $vehicle->slug]) }}" class="btn-primary hidden w-full sm:inline-flex">Check Availability<span class="sr-only"> for {{ $vehicle->name }}</span></a>
    </div>
</article>
