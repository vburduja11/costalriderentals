@props(['tone' => 'success', 'icon' => null])
{{-- Figma "Admin/Badge": success, info, warning, danger, neutral --}}
<span {{ $attributes->class("crr-badge crr-badge--{$tone}") }}>
    @if ($icon)
        <x-filament::icon :icon="$icon" class="crr-badge__icon" />
    @endif
    {{ $slot }}
</span>
