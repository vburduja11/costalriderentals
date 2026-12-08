{{-- Figma "Extras & equipment" (173:8126) --}}
<x-filament-panels::page>
    <div class="crr-extras-grid">
        @foreach ($cards as $c)
            <article class="crr-card crr-extra">
                <header class="crr-extra__head">
                    <span class="crr-extra__tile crr-tone--{{ $c['addon']->tone }}"><x-filament::icon :icon="$c['icon']" /></span>
                    <div>
                        <h2 class="crr-extra__name">{{ $c['addon']->name }}</h2>
                        @if ($c['addon']->description)<p class="crr-extra__desc">{{ $c['addon']->description }}</p>@endif
                    </div>
                </header>

                <div class="crr-extra__stock">
                    <p @class(['crr-extra__free', 'is-out' => $c['tracks'] && $c['free'] === 0])>
                        {{ $c['tracks'] ? "{$c['free']} of {$c['total']} free today" : 'No stock to count' }}
                    </p>
                    <x-status-badge :tone="$c['stock'][0]" :icon="$c['stock'][1]">{{ $c['stock'][2] }}</x-status-badge>
                </div>
                @if ($c['tracks'])
                    <div class="crr-extra__bar crr-tone--{{ $c['addon']->tone }}" role="progressbar" aria-valuenow="{{ $c['inUse'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="In use">
                        <span style="width: {{ $c['inUse'] }}%"></span>
                    </div>
                @endif

                <div class="crr-extra__row">
                    <x-filament::icon icon="heroicon-o-tag" class="crr-extra__row-icon" />
                    <span class="crr-extra__row-label">Price</span>
                    @if ($c['price'])<strong class="crr-extra__row-value">{{ $c['price'] }}</strong>@endif
                    @unless ($c['priceConfirmed'])
                        <x-policy-label :status="\App\Domain\Settings\SettingStatus::PriceToBeConfirmed" />
                    @endunless
                </div>

                @if ($c['editUrl'])
                    <a href="{{ $c['editUrl'] }}" class="crr-set-btn crr-set-btn--block" wire:navigate>
                        <x-filament::icon icon="heroicon-o-pencil" class="crr-set-btn__icon" /> Edit
                    </a>
                @endif
            </article>
        @endforeach

        {{-- Rule 3 --}}
        <article class="crr-card crr-extra">
            <header class="crr-extra__head">
                <span class="crr-extra__tile crr-tone--green"><x-filament::icon icon="heroicon-o-users" /></span>
                <div>
                    <h2 class="crr-extra__name">Additional driver</h2>
                    <p class="crr-extra__desc">Added to the agreement</p>
                </div>
            </header>
            <div class="crr-extra__stock">
                <p class="crr-extra__free">Max drivers per booking</p>
                @if ($driver['max'] && $driver['approved'])
                    <strong class="crr-extra__row-value">{{ $driver['max'] }}</strong>
                @else
                    @if ($driver['max'])<strong class="crr-extra__row-value">{{ $driver['max'] }}</strong>@endif
                    <x-policy-label :status="$driver['status']" />
                @endif
            </div>
            <div class="crr-extra__row">
                <x-filament::icon icon="heroicon-o-tag" class="crr-extra__row-icon" />
                <span class="crr-extra__row-label">Price</span>
                @if ($driver['price'])<strong class="crr-extra__row-value">{{ $driver['price'] }}</strong>@endif
                @unless ($driver['approved'] && $driver['price'])
                    <x-policy-label :status="\App\Domain\Settings\SettingStatus::PriceToBeConfirmed" />
                @endunless
            </div>
            @if ($driver['editUrl'])
                <a href="{{ $driver['editUrl'] }}" class="crr-set-btn crr-set-btn--block" wire:navigate>
                    <x-filament::icon icon="heroicon-o-pencil" class="crr-set-btn__icon" /> Edit
                </a>
            @endif
        </article>
    </div>

    @unless ($pricing['approved'])
        <div class="crr-violet-note">
            <x-filament::icon icon="heroicon-o-currency-dollar" class="crr-violet-note__icon" />
            <p>Per day or per trip? The client still needs to choose how extras are charged.</p>
            <x-policy-label :status="$pricing['status']" />
        </div>
    @endunless
</x-filament-panels::page>
