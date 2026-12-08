@props(['label' => 'Sample data'])
@if (config('site.show_sample_badges'))
    <span {{ $attributes->merge(['class' => 'pill border border-sand-400 bg-sand-100 text-navy-900']) }}>
        <span class="size-1.5 rounded-full bg-sand-400" aria-hidden="true"></span>{{ $label }}
    </span>
@endif
