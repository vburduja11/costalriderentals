@props(['vehicle', 'eager' => false])
@php
    /** @var \App\Models\VehicleClass $vehicle */
    $photo = $vehicle->photoUrl();
@endphp
{{-- Figma "Vehicle Card" (8:156). Hover: aqua border + raised shadow. --}}
<article {{ $attributes->merge(['class' => 'group relative flex flex-col overflow-hidden rounded-[20px] border border-ink-200 bg-white shadow-card transition hover:border-aqua-400 hover:shadow-card-hover focus-within:border-aqua-400']) }}>
    <div class="relative aspect-[400/248] overflow-hidden bg-aqua-100">
        @if ($photo)
            <img src="{{ $photo }}" alt="{{ $vehicle->displayTitle() }} — {{ $vehicle->name }}" class="size-full object-cover" @unless($eager) loading="lazy" @endunless decoding="async">
        @else
            <div class="grid size-full place-items-center text-teal-600"><x-site.icon name="car" class="size-16" stroke="1.25" /></div>
        @endif
        <x-site.sample-badge class="absolute top-4 left-4" />
    </div>
    <div class="flex flex-1 flex-col gap-3 px-4 pt-4 pb-4 sm:gap-[18px] sm:px-6 sm:pt-[22px] sm:pb-6">
        <div class="flex flex-col items-start gap-1.5">
            <span class="pill bg-aqua-100 text-teal-700">{{ $vehicle->name }}</span>
            <h3 class="font-display text-[18px] leading-6 font-bold text-navy-900 sm:t-h3">{{ $vehicle->displayTitle() }}</h3>
            <p class="t-small text-ink-500">{{ $vehicle->displaySubtitle() }}</p>
        </div>
        <ul class="flex flex-wrap gap-3 t-caption font-semibold text-navy-900 sm:gap-5 sm:t-label">
            <li class="flex items-center gap-1.5"><x-site.icon name="users" class="size-[18px] text-teal-600" />{{ $vehicle->seats }} seats</li>
            <li class="flex items-center gap-1.5"><x-site.icon name="luggage" class="size-[18px] text-teal-600" />{{ $vehicle->bags }} {{ str('bag')->plural($vehicle->bags) }}</li>
            <li class="flex items-center gap-1.5"><x-site.icon name="transmission" class="size-[18px] text-teal-600" />{{ $vehicle->transmission }}</li>
        </ul>
        <div class="hidden h-px bg-ink-200 sm:block"></div>
        <div class="mt-auto flex items-center justify-between">
            <p class="flex items-baseline gap-1"><span class="t-price text-navy-900">{{ \App\Support\Money::format($vehicle->daily_rate_cents, short: true) }}</span><span class="t-small text-ink-500">/ day</span></p>
            <a href="{{ route('book', ['class' => $vehicle->slug]) }}" class="btn-primary h-10 px-5 text-[15px] sm:hidden">Book<span class="sr-only"> {{ $vehicle->name }}</span></a>
            <a href="{{ route('cars.show', $vehicle->slug) }}" class="btn-link hidden sm:inline-flex">View Details <x-site.icon name="arrow-right" /><span class="sr-only"> for {{ $vehicle->name }}</span></a>
        </div>
        <a href="{{ route('book', ['class' => $vehicle->slug]) }}" class="btn-primary hidden w-full sm:inline-flex">Check Availability<span class="sr-only"> for {{ $vehicle->name }}</span></a>
    </div>
</article>
