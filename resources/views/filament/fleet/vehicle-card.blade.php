@php
    /** @var \App\Models\Vehicle $record */
    $record = $getRecord();
    $photo = $record->primaryPhotoUrl();
    $block = $record->blocks->first();
    $next = match (true) {
        $record->status === \App\Enums\VehicleStatus::Maintenance && $block => $block->reason.' · since '.$block->starts_at->format('M j'),
        $record->status === \App\Enums\VehicleStatus::OutOfService => 'Not available for booking',
        default => 'No bookings yet',
    };
@endphp
{{-- Figma "Vehicle" card (171:7349) --}}
<article class="crr-vehicle-card">
    <div class="crr-vehicle-card__photo">
        @if ($photo)
            <img src="{{ $photo }}" alt="{{ $record->photos->first()?->alt ?: $record->title() }}" loading="lazy">
        @else
            <x-filament::icon icon="heroicon-o-truck" class="crr-vehicle-card__placeholder" />
        @endif
    </div>
    <div class="crr-vehicle-card__body">
        <x-status-badge :tone="$record->status->tone()" :icon="$record->status->icon()">{{ $record->status->label() }}</x-status-badge>
        <p class="crr-vehicle-card__title">{{ $record->title() }}</p>
        <p class="crr-vehicle-card__meta">{{ $record->vehicleClass->name }} · {{ $record->seats }} seats · {{ $record->unit_number }}</p>
        <div class="crr-vehicle-card__next">
            <x-filament::icon :icon="$record->status === \App\Enums\VehicleStatus::Maintenance ? 'heroicon-o-clock' : 'heroicon-o-calendar'" class="crr-vehicle-card__next-icon" />
            <span class="crr-vehicle-card__next-text">{{ $next }}</span>
            <span class="crr-vehicle-card__price">{{ \App\Support\Money::format($record->dailyRateCents(), short: true) }}/day</span>
        </div>
    </div>
</article>
