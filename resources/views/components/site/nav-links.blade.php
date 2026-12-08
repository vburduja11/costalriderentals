@props(['size' => 'sm'])
@php
    $classes = \App\Models\VehicleClass::query()->where('is_active', true)->where('shown_online', true)->orderBy('sort')->get(['name', 'slug']);
    $active = fn (string $pattern) => request()->routeIs($pattern);
    $base = $size === 'lg'
        ? 'flex h-[48px] items-center rounded-full px-[18px] font-display text-[17px] font-bold'
        : 'flex h-10 items-center rounded-full px-4 t-label';
    $link = fn (bool $on) => $base.' '.($on ? 'bg-teal-600 text-white' : 'text-navy-900 hover:bg-ink-50');
@endphp
<nav aria-label="Main" {{ $attributes->merge(['class' => 'flex items-center gap-1']) }}>
    <a href="{{ route('home') }}" class="{{ $link($active('home')) }}" @if($active('home')) aria-current="page" @endif>Home</a>
    <div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
        <button type="button" class="{{ $link($active('cars.*') || $active('book*')) }} gap-1.5" :aria-expanded="open" aria-haspopup="true" @click="open = !open">
            Rent a Car <x-site.icon name="chevron-down" class="size-4" />
        </button>
        <div x-cloak x-show="open" x-transition.opacity class="absolute left-0 z-50 mt-2 w-60 rounded-2xl border border-ink-200 bg-white p-2 shadow-card-hover">
            <a href="{{ route('cars.index') }}" class="block rounded-xl px-3 py-2.5 t-label hover:bg-ink-50">All vehicles</a>
            @foreach ($classes as $c)
                <a href="{{ route('cars.show', $c->slug) }}" class="block rounded-xl px-3 py-2.5 t-small text-navy-900 hover:bg-ink-50">{{ $c->name }}</a>
            @endforeach
        </div>
    </div>
    @foreach ([['about', 'About Us'], ['faq', 'FAQ'], ['contact', 'Contact']] as [$name, $label])
        <a href="{{ route($name) }}" class="{{ $link($active($name)) }}" @if($active($name)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
