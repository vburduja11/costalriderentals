@props(['id' => 'mobile-menu'])
@php $site = config('site'); @endphp
<div id="{{ $id }}" x-cloak x-show="menu" x-transition.opacity class="border-t border-ink-200 bg-white lg:hidden" @keydown.escape.window="menu = false">
    <nav aria-label="Mobile" class="site-container flex flex-col gap-1 py-4">
        @foreach ([['Home', route('home')], ['Rent a Car', route('cars.index')], ['About Us', route('home').'#about'], ['FAQ', route('home').'#faq'], ['Contact', '#contact']] as [$label, $href])
            <a href="{{ $href }}" @click="menu = false" class="flex h-12 items-center rounded-xl px-3 font-display text-[17px] font-bold text-navy-900 hover:bg-ink-50">{{ $label }}</a>
        @endforeach
        <a href="{{ route('book') }}" class="btn-primary mt-3 w-full">Book a car</a>
        <a href="tel:{{ $site['phone_e164'] }}" class="btn-outline mt-2 w-full"><x-site.icon name="phone" />Call or Text {{ $site['phone'] }}</a>
    </nav>
</div>
