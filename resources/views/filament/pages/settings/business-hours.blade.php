<x-filament-panels::page>
    <div class="crr-two-col crr-two-col--wide-left">
        <section class="crr-card">
            <header class="crr-card__head crr-card__head--split">
                <h2 class="crr-card__title">Pickup and return hours</h2>
                <x-policy-label :status="$status" />
            </header>
            <form wire:submit="save" class="crr-hours-form">{{ $this->form }}</form>
            <p class="crr-card__note">
                After-hours returns:
                <strong>{{ $afterHours === null ? 'not decided' : ($afterHours ? 'allowed' : 'not allowed') }}</strong>.
                <a href="{{ $ruleUrl }}" class="crr-link" wire:navigate>Change in Business rules</a>
            </p>
        </section>

        <section class="crr-card">
            <header class="crr-card__head crr-card__head--split">
                <h2 class="crr-card__title">Closed days</h2>
                {{ $this->addClosureAction }}
            </header>
            <ul class="crr-list">
                @forelse ($closures as $c)
                    <li class="crr-list__row">
                        <div><p class="crr-list__title">{{ $c->reason }}</p><p class="crr-list__sub">{{ $c->date->format('l, F j, Y') }}</p></div>
                        {{ ($this->removeClosureAction)(['closure' => $c->id]) }}
                    </li>
                @empty
                    <li class="crr-empty">No closed days planned.</li>
                @endforelse
            </ul>
        </section>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
