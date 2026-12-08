@props(['status', 'decided' => null])
@php
    /** @var \App\Domain\Settings\SettingStatus $status */
    $tone = match ($status) {
        \App\Domain\Settings\SettingStatus::PolicyPending => 'coral',
        \App\Domain\Settings\SettingStatus::PriceToBeConfirmed => 'gold',
        \App\Domain\Settings\SettingStatus::NotConfigured => 'neutral',
        \App\Domain\Settings\SettingStatus::Approved => 'success',
        default => 'violet',
    };
@endphp
{{-- Figma "Admin/Policy Label": marks a value the owner has not decided. Never replace with an invented value. --}}
@if ($status->isApproved())
    <span {{ $attributes->class('crr-badge crr-badge--success') }}>
        <x-filament::icon icon="heroicon-o-check-circle" class="crr-badge__icon" />
        {{ $decided ? 'Decided: '.$decided : 'Approved' }}
    </span>
@else
    <span {{ $attributes->class("crr-policy-label crr-policy-label--{$tone}") }}>
        <x-filament::icon icon="heroicon-o-flag" class="crr-policy-label__icon" />
        {{ $status->label() }}
    </span>
@endif
