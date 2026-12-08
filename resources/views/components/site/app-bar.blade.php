@php
    $site = config('site');
    $items = [
        ['home', 'Home', route('home'), request()->routeIs('home')],
        ['car', 'Fleet', route('cars.index'), request()->routeIs('cars.*')],
        null,
        ['chat', 'FAQ', route('faq'), request()->routeIs('faq')],
        ['phone', 'Call', 'tel:'.$site['phone_e164'], false],
    ];
@endphp
{{-- Figma "Bottom App Bar (fixed)" — phones only. --}}
{{-- Hides while scrolling down, comes back on scroll up or near the bottom of the page (Figma note). --}}
<nav aria-label="Quick links"
     x-data="{ shown: true, y: 0 }"
     x-init="y = window.scrollY"
     @scroll.window.throttle.100ms="const n = window.scrollY; const end = n + innerHeight >= document.documentElement.scrollHeight - 40; if (Math.abs(n - y) > 8) { shown = n < y || n < 80 || end; y = n }"
     @focusin="shown = true"
     :class="shown ? 'translate-y-0' : 'translate-y-full'"
     class="fixed inset-x-0 bottom-0 z-40 border-t border-ink-200 bg-white/95 pb-[env(safe-area-inset-bottom)] shadow-[0_-6px_10px_rgba(7,28,61,0.08)] backdrop-blur transition-transform duration-200 lg:hidden">
    <ul class="mx-auto grid h-[72px] max-w-[480px] grid-cols-5 items-center">
        @foreach ($items as $item)
            @if ($item === null)
                <li class="flex justify-center">
                    <a href="{{ route('book') }}" class="-mt-9 flex flex-col items-center gap-1 t-caption text-navy-900" @if(request()->routeIs('book')) aria-current="page" @endif>
                        <span class="grid size-14 place-items-center rounded-full border-4 border-white bg-teal-600 text-white shadow-card-hover"><x-site.icon name="calendar" class="size-6" /></span>Book
                    </a>
                </li>
            @else
                @php [$icon, $label, $href, $on] = $item; @endphp
                <li class="flex justify-center">
                    <a href="{{ $href }}" @class(['flex flex-col items-center gap-1 t-caption', 'text-teal-700' => $on, 'text-ink-500' => ! $on]) @if($on) aria-current="page" @endif>
                        <span @class(['grid h-8 w-14 place-items-center rounded-full', 'bg-aqua-100' => $on])><x-site.icon :name="$icon" class="size-[22px]" /></span>{{ $label }}
                    </a>
                </li>
            @endif
        @endforeach
    </ul>
</nav>
