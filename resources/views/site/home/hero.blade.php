@php $site = config('site'); @endphp
{{-- Figma 43:1804 "01 · Hero (compact)" for phones. --}}
<section class="bg-gradient-to-b from-[#c9ebfa] to-white px-6 pt-4 pb-4 lg:hidden" aria-labelledby="hero-m-title">
    <h1 id="hero-m-title" class="text-center font-display text-[27px] leading-[30px] font-extrabold tracking-[-0.135px] text-teal-600 italic">Drive the Coast Your Way<span class="sr-only"> — Coastal Ride Rentals, car rentals in Fort Walton Beach and Destin</span></h1>
    <div class="mt-3 h-[120px] overflow-hidden rounded-2xl">
        <img src="{{ asset('images/site/hero-beach-768.webp') }}" alt="Rental cars parked on a white sand beach" class="size-full object-cover object-[center_72%]" fetchpriority="high" width="768" height="432">
    </div>
    <form action="{{ route('book') }}" method="get" class="mt-3 grid grid-cols-2 gap-2.5 rounded-[18px] bg-white p-3 shadow-card-hover" aria-label="Search available vehicles">
        @foreach ([['pickup_date', 'Pickup', $defaults['pickup']], ['return_date', 'Return', $defaults['return']]] as [$field, $label, $value])
            <label class="flex h-14 items-center gap-2 rounded-xl border border-ink-200 bg-ink-50 pr-2.5 pl-3">
                <x-site.icon name="calendar" class="text-teal-600" />
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="t-caption text-ink-500">{{ $label }}</span>
                    <input type="date" name="{{ $field }}" value="{{ $value }}" min="{{ now()->toDateString() }}" required class="w-full min-w-0 appearance-none border-0 bg-transparent p-0 t-label focus:ring-0 focus:outline-none [&::-webkit-calendar-picker-indicator]:hidden">
                </span>
            </label>
        @endforeach
        <label class="relative flex h-14 items-center gap-2 rounded-xl border border-ink-200 bg-ink-50 pr-2.5 pl-3">
            <x-site.icon name="car" class="text-teal-600" />
            <span class="flex min-w-0 flex-1 flex-col">
                <span class="t-caption text-ink-500">Vehicle type</span>
                <select name="class" class="w-full appearance-none border-0 bg-transparent p-0 t-label focus:ring-0 focus:outline-none">
                    <option value="">Any type</option>
                    @foreach ($classes as $c)<option value="{{ $c->slug }}">{{ $c->name }}</option>@endforeach
                </select>
            </span>
        </label>
        <button type="submit" data-test="search-phone" class="btn-primary h-14 px-4"><x-site.icon name="search" />Search</button>
    </form>
    <ul class="-mx-6 mt-3 flex gap-2 overflow-x-auto px-6 pb-1 [scrollbar-width:none]">
        @foreach ([['key', 'Delivery & Pickup Options'], ['shield', 'Clean & Reliable Vehicles'], ['pin', 'Destin • Fort Walton Beach'], ['chat', '24/7 Customer Support']] as [$icon, $text])
            <li class="flex shrink-0 items-center gap-1.5 rounded-full border border-ink-200 bg-white py-[7px] pr-3 pl-2.5 t-caption whitespace-nowrap"><x-site.icon :name="$icon" class="size-4 text-teal-600" />{{ $text }}</li>
        @endforeach
    </ul>
</section>
<p class="flex items-center gap-2 bg-navy-900 px-6 py-3 t-caption text-white lg:hidden"><x-site.icon name="pin" class="size-[18px] text-aqua-400" />{{ $site['address_line1'] }}, {{ $site['address_city'] }}, {{ $site['address_region'] }} {{ $site['address_zip'] }}</p>

{{-- Figma 24:3 "01 · Hero". The hero keeps its own nav; the sticky header slides in after it. --}}
<section id="hero" class="relative isolate hidden overflow-hidden bg-[#bfe6f5] lg:block lg:h-[810px]">
    <picture>
        <source type="image/webp" srcset="{{ asset('images/site/hero-beach-768.webp') }} 768w, {{ asset('images/site/hero-beach-1280.webp') }} 1280w, {{ asset('images/site/hero-beach-1536.webp') }} 1536w" sizes="100vw">
        <img src="{{ asset('images/site/hero-beach-1280.webp') }}" alt="White sand beach with a pier and rental cars parked by the water" fetchpriority="high"
             class="absolute inset-0 -z-20 size-full object-cover object-[center_62%]" width="1536" height="864">
    </picture>
    <img src="{{ asset('images/site/logo-haze.svg') }}" alt="" aria-hidden="true" class="pointer-events-none absolute top-[40px] left-1/2 -z-10 h-[380px] w-[1000px] max-w-none -translate-x-1/2">
    <div class="pointer-events-none absolute inset-x-0 top-[560px] -z-10 hidden h-[200px] bg-gradient-to-b from-transparent via-[#fbf3e4]/50 to-[#fbf3e4]/80 lg:block" aria-hidden="true"></div>

    {{-- Top bar --}}
    <div class="relative mx-auto flex max-w-[1440px] items-start justify-between px-5 pt-4 lg:px-[110px] lg:pt-[22px]">
        <a href="{{ route('home') }}" class="relative hidden flex-col items-center lg:flex" aria-label="Coastal Ride Rentals — home">
            <img src="{{ asset('images/site/swoosh-small.svg') }}" alt="" aria-hidden="true" class="h-[34px] w-[200px]">
            <span class="-mt-3 font-logo text-[46px] leading-[50px] font-bold text-navy-900 italic">Coastal Ride</span>
            <span class="flex items-center gap-2 font-display text-[15px] font-extrabold tracking-[4px] text-navy-900"><span class="h-0.5 w-6 bg-teal-600"></span>RENTALS<span class="h-0.5 w-6 bg-teal-600"></span></span>
        </a>
        <x-site.logo class="lg:hidden" />

        <nav aria-label="Main" class="mt-1 hidden items-center gap-1 xl:flex">
            <a href="{{ route('home') }}" aria-current="page" class="flex h-[40px] items-center rounded-full bg-teal-600 px-[18px] font-display text-[17px] font-bold text-white">Home</a>
            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                <button type="button" class="flex h-[40px] items-center gap-1.5 rounded-full px-[18px] font-display text-[17px] font-bold text-navy-900 hover:bg-white/60" @click="open = !open" :aria-expanded="open" aria-haspopup="true">
                    Rent a Car <x-site.icon name="chevron-down" class="size-4" stroke="2.5" />
                </button>
                <div x-cloak x-show="open" x-transition.opacity class="absolute left-0 z-50 mt-2 w-60 rounded-2xl border border-ink-200 bg-white p-2 shadow-card-hover">
                    <a href="{{ route('cars.index') }}" class="block rounded-xl px-3 py-2.5 t-label hover:bg-ink-50">All vehicles</a>
                    @foreach ($classes as $c)
                        <a href="{{ route('cars.show', $c->slug) }}" class="block rounded-xl px-3 py-2.5 t-small hover:bg-ink-50">{{ $c->name }}</a>
                    @endforeach
                </div>
            </div>
            <a href="#about" class="flex h-[40px] items-center rounded-full px-[18px] font-display text-[17px] font-bold text-navy-900 hover:bg-white/60">About Us</a>
            <a href="#faq" class="flex h-[40px] items-center rounded-full px-[18px] font-display text-[17px] font-bold text-navy-900 hover:bg-white/60">FAQ</a>
            <a href="#contact" class="flex h-[40px] items-center rounded-full px-[18px] font-display text-[17px] font-bold text-navy-900 hover:bg-white/60">Contact</a>
        </nav>

        <a href="tel:{{ $site['phone_e164'] }}" class="hidden items-center gap-4 rounded-[28px] border-[3px] border-[#ffe11a] bg-navy-900 py-2.5 pr-8 pl-6 text-white shadow-card lg:flex">
            <x-site.icon name="phone" class="size-8" />
            <span class="flex flex-col items-center">
                <span class="font-display text-[30px] leading-[34px] font-extrabold">{{ $site['phone'] }}</span>
                <span class="font-display text-[22px] leading-[26px] font-extrabold text-[#ffe11a]">— Call or Text —</span>
            </span>
        </a>
        <div class="flex items-center gap-2 lg:hidden" x-data="{ menu: false }">
            <a href="tel:{{ $site['phone_e164'] }}" class="grid size-11 place-items-center rounded-full border-2 border-[#ffe11a] bg-navy-900 text-white" aria-label="Call or text {{ $site['phone'] }}"><x-site.icon name="phone" /></a>
            <button type="button" class="grid size-11 place-items-center rounded-full bg-white text-navy-900 shadow-card" @click="menu = !menu" :aria-expanded="menu" aria-controls="hero-menu" aria-label="Menu"><x-site.icon name="menu" /></button>
            <div class="absolute inset-x-0 top-full z-50 mt-2 px-5" x-cloak x-show="menu"><div class="rounded-2xl shadow-card-hover"><x-site.mobile-menu id="hero-menu" /></div></div>
        </div>
    </div>

    {{-- Big logo + tagline --}}
    <div class="relative mx-auto mt-6 flex max-w-[1440px] flex-col items-center px-5 text-center lg:absolute lg:inset-x-0 lg:top-[66px] lg:mt-0">
        <img src="{{ asset('images/site/swoosh-hero.svg') }}" alt="" aria-hidden="true" class="h-[34px] w-[270px] lg:h-[57px] lg:w-[459px]">
        <h1 class="-mt-2 lg:-mt-4">
            <span class="block font-logo text-[64px] leading-[68px] font-bold text-navy-900 italic sm:text-[88px] sm:leading-[92px] lg:text-[124px] lg:leading-[128px]">Coastal Ride</span>
            <span class="mt-1 flex items-center justify-center gap-4 font-display text-[24px] leading-[30px] font-bold tracking-[10px] text-navy-900 lg:gap-6 lg:text-[44px] lg:leading-[52px] lg:tracking-[19.8px]">
                <span class="h-[3px] w-12 bg-teal-600 lg:w-[140px]" aria-hidden="true"></span>RENTALS<span class="h-[3px] w-12 bg-teal-600 lg:w-[140px]" aria-hidden="true"></span>
            </span>
            <span class="sr-only"> — car rentals in Fort Walton Beach and Destin, Florida</span>
        </h1>
        <p class="mt-2 font-display text-[26px] leading-[32px] font-extrabold text-teal-600 italic lg:text-[42px] lg:leading-[52px]">Drive the Coast Your Way</p>
    </div>

    {{-- Booking bar --}}
    <div class="relative mx-auto mt-[180px] max-w-[1440px] px-4 sm:mt-[240px] lg:absolute lg:inset-x-0 lg:top-[574px] lg:mt-0 lg:px-[70px]">
        <form action="{{ route('book') }}" method="get" class="grid gap-3 rounded-[26px] bg-white p-3 shadow-[0_24px_48px_-8px_rgba(7,28,61,0.18),0_4px_10px_rgba(7,28,61,0.08)] lg:grid-cols-[1fr_1fr_1fr_330px] lg:items-center lg:gap-[14px] lg:p-3"
              aria-label="Search available vehicles">
            @foreach ([['pickup_date', 'Pickup Date', $defaults['pickup']], ['return_date', 'Return Date', $defaults['return']]] as [$field, $label, $value])
                <label class="relative flex h-[68px] items-center gap-3 rounded-[14px] border border-ink-300 px-4 focus-within:border-teal-600 focus-within:ring-2 focus-within:ring-teal-600/25">
                    <x-site.icon name="calendar" class="size-6 text-teal-600" />
                    <span class="flex min-w-0 flex-1 flex-col">
                        <span class="font-display text-[17px] leading-[22px] font-bold text-navy-900">{{ $label }}</span>
                        <input type="date" name="{{ $field }}" value="{{ $value }}" min="{{ now()->toDateString() }}" required
                               class="w-full appearance-none border-0 bg-transparent p-0 text-[16px] leading-[22px] font-medium text-navy-700 focus:ring-0 focus:outline-none">
                    </span>
                </label>
            @endforeach
            <label class="relative flex h-[68px] items-center gap-3 rounded-[14px] border border-ink-300 px-4 focus-within:border-teal-600 focus-within:ring-2 focus-within:ring-teal-600/25">
                <x-site.icon name="car" class="size-6 text-teal-600" />
                <span class="flex min-w-0 flex-1 flex-col">
                    <span class="font-display text-[17px] leading-[22px] font-bold text-navy-900">Vehicle Type</span>
                    <select name="class" class="w-full appearance-none border-0 bg-transparent p-0 pr-6 text-[16px] leading-[22px] font-medium text-navy-700 focus:ring-0 focus:outline-none">
                        <option value="">Any Type</option>
                        @foreach ($classes as $c)<option value="{{ $c->slug }}">{{ $c->name }}</option>@endforeach
                    </select>
                </span>
                <x-site.icon name="chevron-down" class="pointer-events-none absolute right-4 size-5 text-navy-900" />
            </label>
            <button type="submit" data-test="search-desktop" class="flex h-[68px] items-center justify-center gap-3 rounded-full bg-teal-600 font-display text-[22px] font-extrabold text-white hover:bg-teal-700 lg:text-[24px]">
                <x-site.icon name="search" class="size-6" stroke="2.25" />Search Vehicles
            </button>
        </form>

        {{-- Trust row. "Delivery & Pickup Options" and "24/7 Customer Support" need client confirmation before launch (Figma note). --}}
        <ul class="mt-4 grid grid-cols-2 gap-y-3 rounded-2xl bg-white/85 px-3 py-3 backdrop-blur lg:mt-[10px] lg:flex lg:justify-center lg:rounded-none lg:bg-transparent lg:p-0 lg:backdrop-blur-none">
            @foreach ([['key', 'Delivery &', 'Pickup Options'], ['shield', 'Clean & Reliable', 'Vehicles'], ['pin', 'Destin • Fort Walton Beach', 'and Surrounding Areas'], ['chat', '24/7 Customer Support', null]] as $i => [$icon, $l1, $l2])
                <li @class(['flex items-center gap-3 px-2 lg:px-9', 'lg:border-l-2 lg:border-ink-300' => $i > 0])>
                    <x-site.icon :name="$icon" class="size-8 text-navy-900 lg:size-[46px]" stroke="1.5" />
                    <span class="font-display text-[14px] leading-[18px] font-bold text-navy-900 lg:text-[19px] lg:leading-[26px]">{{ $l1 }}@if($l2)<br>{{ $l2 }}@endif</span>
                </li>
            @endforeach
        </ul>
    </div>

    {{-- Navy wave strip --}}
    <div class="relative mt-6 lg:absolute lg:inset-x-0 lg:bottom-0 lg:mt-0 lg:h-[110px]">
        <img src="{{ asset('images/site/navy-wave.svg') }}" alt="" aria-hidden="true" class="absolute inset-0 -z-10 hidden size-full lg:block">
        <div class="mx-auto flex max-w-[1440px] flex-col items-center gap-3 bg-navy-900 px-5 py-6 lg:h-full lg:flex-row lg:justify-between lg:bg-transparent lg:px-[24px] lg:pt-[34px] lg:pb-0">
            <p class="flex items-center gap-4 text-white lg:gap-6">
                <span class="hidden h-0.5 w-[70px] bg-white lg:block" aria-hidden="true"></span>
                <x-site.icon name="pin" class="size-6 lg:size-8" />
                <span class="font-display text-[18px] font-bold lg:text-[32px] lg:leading-10">{{ $site['address_line1'] }}, {{ $site['address_city'] }}, {{ $site['address_region'] }} {{ $site['address_zip'] }}</span>
                <span class="hidden h-0.5 w-[70px] bg-white lg:block" aria-hidden="true"></span>
            </p>
            <p class="relative -rotate-[7deg] text-center font-script text-[22px] leading-[28px] text-white lg:mr-6 lg:text-[28px] lg:leading-[34px]">
                Explore the Emerald Coast<br>with Confidence!
                <img src="{{ asset('images/site/slogan-underline.svg') }}" alt="" aria-hidden="true" class="absolute -bottom-3 left-1/2 h-4 w-[220px] -translate-x-1/2">
            </p>
        </div>
    </div>
</section>
