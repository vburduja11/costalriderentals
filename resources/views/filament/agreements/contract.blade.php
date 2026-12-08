@php
    $a = $this->record;
    $parts = $this->parts();
    $ready = collect($parts)->where('done', true)->count();
    $first = $a->reservation->customer?->first_name ?? 'the renter';
    $onlySignature = $ready === 4 && ! $parts[4]['done'];
@endphp
<x-filament-panels::page>
    <div class="crr-ready-banner {{ $ready === 5 ? 'is-done' : '' }}" data-test="ready-banner">
        <x-filament::icon :icon="$ready === 5 ? 'heroicon-o-check-circle' : 'heroicon-o-pencil'" class="crr-ready-banner__icon" />
        <div class="crr-ready-banner__text">
            <p class="crr-ready-banner__title">
                @if ($ready === 5) All 5 parts done. Signed and stored.
                @else {{ $ready }} of 5 parts ready.{{ $onlySignature ? ' Only the signature is missing.' : '' }}
                @endif
            </p>
            <p class="crr-ready-banner__sub">
                @if ($a->isOpen()) Hand {{ $first }} the iPad. They read the rules, initial each one, and sign.
                @elseif ($a->isSigned() && ! $parts[4]['done']) {{ $first }} signed online. Add your clerk signature at pickup.
                @else The signed PDF is kept with the booking.
                @endif
            </p>
        </div>
        @if ($a->isOpen())
            <a href="{{ \App\Filament\Resources\Agreements\AgreementResource::getUrl('sign', ['record' => $a]) }}" class="crr-big-btn crr-big-btn--primary crr-ready-banner__btn">
                <x-filament::icon icon="heroicon-o-device-tablet" />Sign on iPad
            </a>
        @endif
    </div>

    <div class="crr-list">
        @foreach ($parts as $p)
            <a href="{{ \App\Filament\Resources\Agreements\AgreementResource::getUrl('full', ['record' => $a]) }}#{{ $p['key'] }}" class="crr-part {{ $p['done'] ? '' : 'is-waiting' }}" data-test="part-{{ $p['key'] }}">
                <span class="crr-part__icon"><x-filament::icon :icon="$p['icon']" /></span>
                <span class="crr-part__text">
                    <span class="crr-part__title">{{ $p['title'] }}</span>
                    <span class="crr-part__line">{{ $p['line'] }}</span>
                </span>
                @if ($p['label'])<x-policy-label :status="$p['label']" />@endif
                @if ($p['done'])
                    <x-status-badge tone="success" icon="heroicon-o-check-circle">Done</x-status-badge>
                @else
                    <x-status-badge tone="warning" icon="heroicon-o-clock">Waiting</x-status-badge>
                @endif
                <x-filament::icon icon="heroicon-o-chevron-right" class="crr-part__chevron" />
            </a>
        @endforeach
    </div>

    <a href="{{ \App\Filament\Resources\Agreements\AgreementResource::getUrl('full', ['record' => $a]) }}" class="crr-link crr-show-all">
        <x-filament::icon icon="heroicon-o-document-text" />Show every field from the paper form
    </a>
    <p class="crr-privacy crr-privacy--muted"><x-filament::icon icon="heroicon-o-lock-closed" />License number, birth date and policy number stay hidden.</p>
</x-filament-panels::page>
