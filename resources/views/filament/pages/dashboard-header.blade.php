{{-- Figma "Operations Dashboard › Greeting" --}}
<header class="crr-greeting crr-greeting--actions">
    <div>
        <p class="crr-greeting__date">{{ $date }}</p>
        <h1 class="crr-greeting__title">{{ $greeting }}, {{ $firstName }}</h1>
        <p class="crr-greeting__summary">{{ $summary }}</p>
    </div>
    @if ($canBook)
        <div class="crr-greeting__actions">
            <x-filament::button tag="a" :href="\App\Filament\Resources\Reservations\ReservationResource::getUrl('index', ['tab' => 'all'])" size="lg" icon="heroicon-o-magnifying-glass" class="crr-btn crr-btn--secondary">Find a booking</x-filament::button>
            <x-filament::button tag="a" :href="\App\Filament\Resources\Reservations\ReservationResource::getUrl('create')" size="lg" icon="heroicon-o-plus" class="crr-btn crr-btn--primary">New reservation</x-filament::button>
        </div>
    @endif
</header>
