@php $photo = $class->photoUrl(); @endphp
<x-site.layout :title="$class->name.' rental'" :description="$class->displayTitle().' or similar — '.$class->seats.' seats, '.$class->bags.' bags. Rent in Fort Walton Beach and Destin, FL.'">
    <section class="bg-ink-50 py-10 lg:py-16">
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
                        <a href="{{ route('book', ['class' => $class->slug]) }}" class="btn-primary flex-1">Check Availability</a>
                        <a href="tel:{{ config('site.phone_e164') }}" class="btn-outline flex-1"><x-site.icon name="phone" />Call or Text</a>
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
        <section class="bg-white py-16 lg:py-24">
            <div class="site-container">
                <h2 class="t-h2">More ways to drive the coast</h2>
                <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($others as $c)<x-site.vehicle-card :vehicle="$c" />@endforeach
                </div>
            </div>
        </section>
    @endif
</x-site.layout>
