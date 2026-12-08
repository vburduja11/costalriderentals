@php($city = app(\App\Domain\Settings\Policy::class)->value('business.city'))
{{-- Figma "Admin/Top Bar › Location". One office (spec A); the list grows if more open. --}}
<x-filament::dropdown placement="bottom-end" teleport>
    <x-slot name="trigger">
        <button type="button" class="crr-location-pill">
            {{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::OutlinedMapPin, attributes: new \Illuminate\View\ComponentAttributeBag(['class' => 'crr-location-pill__pin'])) }}
            <span>{{ $city ?? 'Office' }}</span>
            {{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::ChevronDown, attributes: new \Illuminate\View\ComponentAttributeBag(['class' => 'crr-location-pill__chevron'])) }}
        </button>
    </x-slot>

    <x-filament::dropdown.list>
        <x-filament::dropdown.list.item icon="heroicon-m-check" color="primary">
            {{ $city ?? 'Office' }} office
        </x-filament::dropdown.list.item>
    </x-filament::dropdown.list>
</x-filament::dropdown>
