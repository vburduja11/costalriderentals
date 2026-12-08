@props(['id', 'title', 'icon', 'number' => null])
{{-- One numbered card on a policy page; the contents list highlights it while it's in view. --}}
<section id="{{ $id }}" data-legal-section data-reveal aria-labelledby="{{ $id }}-title" {{ $attributes->merge(['class' => 'scroll-mt-28 card p-6 lg:p-9']) }}>
    <h2 id="{{ $id }}-title" class="mb-4 flex items-center gap-3 t-h3">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-navy-900 text-aqua-400">
            @if ($number !== null)<span class="font-display text-[16px] font-extrabold">{{ $number }}</span>@else<x-site.icon :name="$icon" />@endif
        </span>
        {{ $title }}
    </h2>
    <div class="flex flex-col gap-3 t-body text-ink-500 [&_strong]:font-semibold [&_strong]:text-navy-900">
        {{ $slot }}
    </div>
</section>
