<x-filament-panels::page>
    {{-- Figma "Progress banner" --}}
    <section class="crr-progress-banner">
        <div class="crr-progress-banner__text">
            <p class="crr-progress-banner__title">{{ $approved }} of {{ $total }} rules set</p>
            <p class="crr-progress-banner__sub">Until the owner decides, the site shows “Needs client approval” wherever a rule is used.</p>
        </div>
        <div class="crr-progress-banner__bar" role="progressbar" aria-label="{{ $approved }} of {{ $total }} rules set" aria-valuemin="0" aria-valuemax="{{ $total }}" aria-valuenow="{{ $approved }}">
            <span style="width: {{ $total ? round($approved / $total * 100, 1) : 0 }}%"></span>
        </div>
    </section>

    <div class="crr-rule-columns">
        @foreach ($columns as $column)
            <div class="crr-rule-column">
                @foreach ($column as $card)
                    <section class="crr-rule-card">
                        <header class="crr-rule-card__head">
                            <span class="crr-icon-tile crr-icon-tile--{{ $card['group']->value }}">
                                <x-filament::icon :icon="$card['group']->icon()" />
                            </span>
                            <h2 class="crr-rule-card__title">{{ $card['group']->label() }}</h2>
                            <span class="crr-rule-card__count">{{ $card['set'] }} of {{ count($card['rules']) }} set</span>
                        </header>

                        @foreach ($card['rules'] as $row)
                            <div class="crr-rule-row">
                                <div class="crr-rule-row__text">
                                    <p class="crr-rule-row__title">{{ $row['rule']->title }}</p>
                                    <p class="crr-rule-row__hint">{{ $row['rule']->hint }}</p>
                                </div>
                                <x-policy-label :status="$row['status']" :decided="$row['decided']" />
                                <a href="{{ $row['url'] }}" class="crr-set-btn" wire:navigate>
                                    <x-filament::icon icon="heroicon-o-pencil" class="crr-set-btn__icon" />
                                    Set
                                </a>
                            </div>
                        @endforeach
                    </section>
                @endforeach
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
