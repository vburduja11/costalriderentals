@props(['driving' => false, 'tone' => 'teal'])
@php
    [$body, $glass] = match ($tone) {
        'aqua' => ['#42c7d5', '#e3f6f8'],
        'sand' => ['#e8b96a', '#fbf3e4'],
        default => ['#008fa5', '#e3f6f8'],
    };
@endphp
{{-- A small side-view car (44×22) for the site's motion: wheels spin and the body bobs while it drives. --}}
<svg {{ $attributes->class(['road-car', 'is-driving' => $driving]) }} width="44" height="22" viewBox="0 0 44 22" fill="none" aria-hidden="true" focusable="false">
    <g class="body">
        <path d="M3 14.5c0-1.9 1.2-3.5 3-4l5.2-1.4 5-4.6C17.4 3.5 19 3 20.6 3h8.2c1.7 0 3.3.8 4.3 2.1l3.2 4.1 2.6.7c1.8.5 3.1 2.1 3.1 4v2.6c0 .8-.7 1.5-1.5 1.5H4.5C3.7 18 3 17.3 3 16.5v-2Z" fill="{{ $body }}"/>
        <path d="M14.6 9 18.4 5.6c.5-.4 1.1-.6 1.7-.6h4.2V9h-9.7ZM26.3 9V5h2.5c1 0 1.9.5 2.5 1.2L33.6 9h-7.3Z" fill="{{ $glass }}"/>
        <rect x="38.2" y="11.2" width="2.6" height="1.8" rx=".9" fill="#fbf3e4"/>
        <rect x="3.6" y="11.6" width="2" height="1.6" rx=".8" fill="#c2412d" opacity=".85"/>
    </g>
    <g class="wheel"><circle cx="12" cy="17.5" r="3.6" fill="#071c3d"/><circle cx="12" cy="17.5" r="1.4" fill="#dce6ee"/><path d="M12 14.6v1.2" stroke="#dce6ee" stroke-width=".9" stroke-linecap="round"/></g>
    <g class="wheel"><circle cx="33" cy="17.5" r="3.6" fill="#071c3d"/><circle cx="33" cy="17.5" r="1.4" fill="#dce6ee"/><path d="M33 14.6v1.2" stroke="#dce6ee" stroke-width=".9" stroke-linecap="round"/></g>
</svg>
