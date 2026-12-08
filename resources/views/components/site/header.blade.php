@props(['hero' => false])
@php $site = config('site'); @endphp
{{-- Figma "Header / Desktop Sticky". On the homepage it slides in once the hero has scrolled away. --}}
<header
    x-data="{ shown: {{ $hero ? 'false' : 'true' }}, menu: false }"
    @if ($hero) x-init="const io = new IntersectionObserver(([e]) => shown = !e.isIntersecting, { rootMargin: '-120px 0px 0px 0px' }); io.observe(document.getElementById('hero'))" @endif
    :class="shown ? 'lg:translate-y-0' : 'lg:-translate-y-full'"
    class="{{ $hero ? 'sticky top-0 lg:fixed lg:inset-x-0 lg:-translate-y-full' : 'sticky top-0' }} z-40 border-b border-ink-200 bg-white/95 shadow-[0_12px_16px_rgba(7,28,61,0.07),0_2px_3px_rgba(7,28,61,0.06)] backdrop-blur transition-transform duration-300"
    @if ($hero) :inert="!shown && window.matchMedia('(min-width: 1024px)').matches" @endif
>
    <div class="site-container flex h-16 items-center justify-between lg:h-[76px]">
        <x-site.logo />
        <x-site.nav-links class="hidden lg:flex" />
        <div class="hidden items-center gap-3 lg:flex">
            <a href="tel:{{ $site['phone_e164'] }}" class="btn-outline"><x-site.icon name="phone" />{{ $site['phone'] }}</a>
            <a href="{{ route('cars.index') }}" class="btn-primary">Browse Vehicles</a>
        </div>
        <div class="flex items-center gap-2 lg:hidden">
            <a href="tel:{{ $site['phone_e164'] }}" class="grid size-11 place-items-center rounded-full bg-aqua-100 text-teal-700" aria-label="Call or text {{ $site['phone'] }}"><x-site.icon name="phone" /></a>
            <button type="button" class="grid size-11 place-items-center rounded-full text-navy-900" @click="menu = !menu" :aria-expanded="menu" aria-controls="mobile-menu" aria-label="Menu">
                <x-site.icon name="menu" x-show="!menu" /><x-site.icon name="x" x-show="menu" x-cloak />
            </button>
        </div>
    </div>
    <x-site.mobile-menu />
</header>
