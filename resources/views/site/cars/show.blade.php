@php $photo = $class->photoUrl(); @endphp
<x-site.layout :appBar="false" :title="$class->name.' rental'" :description="$class->displayTitle().' or similar — '.$class->seats.' seats, '.$class->bags.' bags. Rent in Fort Walton Beach and Destin, FL.'">
    {{-- Phones: Figma M03 "Vehicle detail" — full-width photo, info sheet, sticky Book bar. --}}
    <section class="md:hidden" aria-labelledby="car-title-m">
        <div class="relative h-[300px] bg-aqua-100">
            @if ($photo)
                <img src="{{ $photo }}" alt="{{ $class->displayTitle() }} — {{ $class->name }}" class="size-full object-cover" fetchpriority="high">
            @else
                <div class="grid size-full place-items-center text-teal-600"><x-site.icon name="car" class="size-24" stroke="1" /></div>
            @endif
            <a href="{{ route('cars.index') }}" class="absolute top-4 left-4 grid size-10 place-items-center rounded-full bg-white text-navy-900 shadow-card" aria-label="Back to the fleet"><x-site.icon name="chevron-left" /></a>
            <x-site.sample-badge class="absolute top-[22px] right-4" />
        </div>
        <div class="relative -mt-7 flex flex-col gap-4 rounded-t-[28px] bg-white px-5 pt-6 pb-8">
            <p class="t-eyebrow text-teal-700">{{ $class->name }}</p>
            <div>
                <h1 id="car-title-m" class="font-display text-[30px] leading-[38px] font-extrabold tracking-[-0.5px]">{{ $class->displayTitle() }}</h1>
                <p class="t-small text-ink-500">{{ $class->displaySubtitle() }}</p>
            </div>
            <ul class="grid grid-cols-3 gap-2.5">
                @foreach ([['users', $class->seats.' seats'], ['luggage', $class->bags.' '.str('bag')->plural($class->bags)], ['transmission', $class->transmission]] as [$icon, $text])
                    <li class="flex flex-col items-center gap-1.5 rounded-xl bg-ink-50 p-3 t-caption"><x-site.icon :name="$icon" class="text-teal-600" />{{ $text }}</li>
                @endforeach
            </ul>
            <div class="flex items-center justify-between rounded-xl bg-aqua-100 p-4">
                <div>
                    <p class="flex items-baseline gap-1"><span class="t-price">{{ \App\Support\Money::format($class->daily_rate_cents, short: true) }}</span><span class="t-small text-ink-500">/day</span></p>
                    <p class="t-caption text-navy-700">@if (config('site.show_sample_badges'))Sample rate · @endif taxes and fees shown at checkout</p>
                </div>
            </div>
            @if ($class->description)<p class="t-small text-navy-900">{{ $class->description }}</p>@endif
            <h2 class="t-h4">Before you book</h2>
            <ul class="flex flex-col gap-3" role="list">
                @foreach ([$age, $deposit, $fuel] as $item)
                    @if ($item)
                        <li class="flex items-start gap-3">
                            <x-site.icon :name="$item['icon']" class="mt-0.5 text-teal-600" />
                            <p class="flex-1 t-small text-navy-700"><span class="font-semibold text-navy-900">{{ $item['title'] }}.</span> {{ $item['text'] }}</p>
                            <x-site.policy-label :status="$item['status']" />
                        </li>
                    @endif
                @endforeach
            </ul>
            <a href="tel:{{ config('site.phone_e164') }}" class="btn-link text-[15px]"><x-site.icon name="phone" class="size-[18px]" />Questions? Call or text {{ config('site.phone') }}</a>
        </div>
        {{-- Figma "Mobile Checkout Bar" --}}
        <div class="fixed inset-x-0 bottom-0 z-40 flex items-center justify-between gap-4 border-t border-ink-200 bg-white px-5 pt-3 pb-[calc(16px+env(safe-area-inset-bottom))] shadow-[0_-6px_10px_rgba(8,28,61,0.08)]">
            <div>
                <p class="t-caption text-ink-500">{{ $class->name }} · from</p>
                <p class="t-h4">{{ \App\Support\Money::format($class->daily_rate_cents, short: true) }}<span class="t-caption font-medium text-ink-500">/day</span></p>
            </div>
            <a href="{{ route('book', ['class' => $class->slug]) }}" class="btn-primary">Check dates <x-site.icon name="arrow-right" /></a>
        </div>
    </section>

    <section class="hidden bg-ink-50 py-10 md:block lg:py-16">
        <div class="site-container">
            <nav aria-label="Breadcrumb" class="mb-6 t-small text-ink-500">
                <a href="{{ route('home') }}" class="hover:text-teal-700">Home</a> <span aria-hidden="true">/</span>
                <a href="{{ route('cars.index') }}" class="hover:text-teal-700">Fleet</a> <span aria-hidden="true">/</span>
                <span aria-current="page" class="text-navy-900">{{ $class->name }}</span>
            </nav>
            <div class="grid gap-10 lg:grid-cols-[1.2fr_1fr] lg:items-center">
                <div class="relative aspect-[16/10] overflow-hidden rounded-[28px] bg-aqua-100 shadow-card-hover">
                    @if ($photo)
                        <img src="{{ $photo }}" alt="{{ $class->displayTitle() }} — {{ $class->name }}" class="size-full object-cover" fetchpriority="high">
                    @else
                        <div class="grid size-full place-items-center text-teal-600"><x-site.icon name="car" class="size-24" stroke="1" /></div>
                    @endif
                    <x-site.sample-badge class="absolute top-5 left-5" />
                </div>
                <div class="flex flex-col items-start gap-5">
                    <span class="pill bg-aqua-100 text-teal-700">{{ $class->name }}</span>
                    <h1 class="t-display">{{ $class->displayTitle() }}</h1>
                    <p class="t-body-lg text-ink-500">{{ $class->displaySubtitle() }}</p>
                    @if ($class->description)<p class="t-body text-navy-900">{{ $class->description }}</p>@endif
                    <ul class="flex flex-wrap gap-6 t-label">
                        <li class="flex items-center gap-2"><x-site.icon name="users" class="text-teal-600" />{{ $class->seats }} seats</li>
                        <li class="flex items-center gap-2"><x-site.icon name="luggage" class="text-teal-600" />{{ $class->bags }} {{ str('bag')->plural($class->bags) }}</li>
                        <li class="flex items-center gap-2"><x-site.icon name="car" class="text-teal-600" />{{ $class->doors }} doors</li>
                        <li class="flex items-center gap-2"><x-site.icon name="transmission" class="text-teal-600" />{{ $class->transmission }}</li>
                    </ul>
                    <div class="h-px w-full bg-ink-200"></div>
                    <p class="flex items-baseline gap-1.5"><span class="t-price">{{ \App\Support\Money::format($class->daily_rate_cents, short: true) }}</span><span class="t-small text-ink-500">/ day · taxes and fees shown at checkout</span></p>
                    <div class="flex w-full flex-col gap-3 sm:flex-row">
                        <a href="{{ route('book', ['class' => $class->slug]) }}" class="btn-primary sm:flex-1">Check Availability</a>
                        <a href="tel:{{ config('site.phone_e164') }}" class="btn-outline sm:flex-1"><x-site.icon name="phone" />Call or Text</a>
                    </div>
                    <ul class="grid w-full gap-3 rounded-2xl border border-ink-200 bg-white p-5" role="list">
                        @foreach ([$age, $deposit] as $item)
                            @if ($item)
                                <li class="flex items-start gap-3">
                                    <x-site.icon :name="$item['icon']" class="mt-0.5 text-teal-600" />
                                    <div class="flex-1"><p class="t-label">{{ $item['title'] }}</p><p class="t-small text-ink-500">{{ $item['text'] }}</p></div>
                                    <x-site.policy-label :status="$item['status']" />
                                </li>
                            @endif
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </section>
    @if ($others->isNotEmpty())
        <section class="bg-ink-50 py-9 md:bg-white lg:py-24">
            <div class="site-container">
                <h2 class="t-h2">More ways to drive the coast</h2>
                <div class="-mx-5 mt-4 flex snap-x snap-mandatory gap-3 overflow-x-auto px-5 pb-2 [scrollbar-width:none] sm:mx-0 sm:mt-10 sm:grid sm:grid-cols-2 sm:gap-6 sm:overflow-visible sm:px-0 lg:grid-cols-3">
                    @foreach ($others as $c)<x-site.vehicle-card :vehicle="$c" class="w-[260px] shrink-0 snap-start sm:w-auto" />@endforeach
                </div>
            </div>
        </section>
    @endif
</x-site.layout>
