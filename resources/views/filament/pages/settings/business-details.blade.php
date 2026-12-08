<x-filament-panels::page>
    <form wire:submit="save" class="crr-details-form">
        {{ $this->form }}

        <div class="crr-details-form__actions">
            <a href="{{ \App\Filament\Pages\Settings\BusinessRules::getUrl() }}" class="crr-btn--link" wire:navigate>Back to rules</a>
            {{ $this->testEmailAction }}
            {{ $this->saveAction }}
        </div>
    </form>

    <x-filament-actions::modals />
</x-filament-panels::page>
