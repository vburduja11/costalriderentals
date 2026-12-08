<x-filament-panels::page>
    <div class="crr-setup">
        {{-- Figma "Groups" --}}
        <nav class="crr-setup-groups" aria-label="Rule groups">
            @foreach ($groups as $g)
                <button
                    type="button"
                    wire:click="goToRule({{ $g['first'] }})"
                    @class(['crr-setup-group', 'is-active' => $g['group'] === $definition->group])
                >
                    <x-filament::icon :icon="$g['group']->icon()" class="crr-setup-group__icon" />
                    <span class="crr-setup-group__label">{{ $g['group']->label() }}</span>
                    <span class="crr-setup-group__count">{{ $g['set'] }}/{{ $g['count'] }}</span>
                </button>
            @endforeach
        </nav>

        {{-- Figma "Question" --}}
        <section class="crr-setup-question" wire:key="rule-{{ $definition->number }}">
            <div class="crr-setup-question__eyebrow">
                <span>{{ $definition->group->label() }}</span>
                <x-policy-label :status="$status" />
            </div>

            <h2 class="crr-setup-question__title">{{ $definition->question }}</h2>

            @if ($definition->paperHint)
                <p class="crr-setup-question__hint">
                    <x-filament::icon icon="heroicon-o-information-circle" class="crr-setup-question__hint-icon" />
                    {{ $definition->paperHint }}
                </p>
            @endif

            @foreach ($managed as $m)
                <div class="crr-setup-question__managed">
                    <p>Set on <a href="{{ $m['url'] }}" class="crr-link" wire:navigate>{{ $m['screen'] }}</a>: <strong>{{ $m['summary'] }}</strong>.</p>
                    @if ($m['missing'])
                        <ul>
                            @foreach (array_slice($m['missing'], 0, 4) as $gap)<li>{{ $gap }}</li>@endforeach
                        </ul>
                    @endif
                </div>
            @endforeach

            @if ($hasForm)
                <form wire:submit.prevent="mountAction('saveAndNext')" class="crr-setup-question__form">
                    {{ $this->form }}
                </form>
            @endif

            <p class="crr-setup-question__shows">
                <x-filament::icon icon="heroicon-o-check" class="crr-setup-question__shows-icon" />
                Shows on {{ $definition->showsOn }}.
            </p>

            <div class="crr-setup-question__buttons">
                {{ $this->skipAction }}
                <span class="crr-spacer"></span>
                {{ $this->approveAction }}
                {{ $this->saveAndNextAction }}
            </div>
        </section>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
