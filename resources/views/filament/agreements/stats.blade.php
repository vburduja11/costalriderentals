{{-- Figma 170:6582 stat tiles --}}
<div class="crr-stat-cards">
    @foreach ($tiles as $t)
        <div class="crr-stat-card">
            <span class="crr-icon-tile crr-tone--{{ $t['tone'] }}"><x-filament::icon :icon="$t['icon']" /></span>
            <div>
                <p class="crr-stat-card__value">{{ $t['value'] }}</p>
                <p class="crr-stat-card__title">{{ $t['title'] }}</p>
                <p class="crr-stat-card__sub">{{ $t['sub'] }}</p>
            </div>
        </div>
    @endforeach
</div>
