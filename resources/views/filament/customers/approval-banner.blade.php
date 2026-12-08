{{-- Figma "Customers — List" banner: drivers waiting for approval before pickup. --}}
@if ($count > 0 && $next)
    <div class="crr-approval-banner" data-test="approval-banner">
        <span class="crr-approval-banner__icon"><x-filament::icon icon="heroicon-o-identification" /></span>
        <div class="crr-approval-banner__text">
            <p class="crr-approval-banner__title">{{ $count }} {{ str('driver')->plural($count) }} {{ $count === 1 ? 'needs' : 'need' }} approval before pickup</p>
            <p class="crr-approval-banner__sub">{{ $next->customer->fullName() }} picks up {{ $next->pickup_at->isToday() ? 'today' : $next->pickup_at->format('D, M j') }} at {{ $next->pickup_at->format('g:i A') }}.</p>
        </div>
        <a href="{{ \App\Filament\Resources\Customers\CustomerResource::getUrl('view', ['record' => $next->customer]) }}" class="fi-btn fi-size-md crr-btn crr-btn--primary">
            <x-filament::icon icon="heroicon-o-user-plus" class="fi-icon" />Review now
        </a>
    </div>
@endif
