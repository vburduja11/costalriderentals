@props(['dark' => false])
<p {{ $attributes->merge(['class' => 'hidden items-center gap-2 t-eyebrow lg:flex '.($dark ? 'text-sand-400' : 'text-teal-600')]) }}>
    <x-site.icon name="waves" class="size-[18px]" />{{ $slot }}
</p>
