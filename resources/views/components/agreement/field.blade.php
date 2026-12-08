@props(['label', 'value' => null, 'verified' => false, 'locked' => false, 'wide' => false, 'muted' => false, 'empty' => '—'])
{{-- Figma "Every field" box: uppercase label, optional Verified check, value (slot or value). --}}
<div {{ $attributes->class(['crr-field', 'crr-field--wide' => $wide]) }}>
    <span class="crr-field__label">{{ $label }}
        @if ($verified)<span class="crr-field__verified"><x-filament::icon icon="heroicon-o-check-circle" />Verified</span>@endif
    </span>
    <span @class(['crr-field__value', 'crr-field__value--muted' => $muted || ($slot->isEmpty() && ($value === null || $value === ''))])>
        @if ($locked)<x-filament::icon icon="heroicon-o-lock-closed" class="crr-field__lock" />@endif
        @if ($slot->isNotEmpty()){{ $slot }}@else{{ ($value === null || $value === '') ? $empty : $value }}@endif
    </span>
</div>
