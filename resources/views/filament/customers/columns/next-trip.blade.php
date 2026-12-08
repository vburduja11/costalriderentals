@php
    $r = $getRecord()->reservations->first();
    $when = $r ? match (true) {
        $r->status === \App\Enums\ReservationStatus::CheckedOut => 'Renting now',
        $r->pickup_at->isToday() => 'Today · '.$r->pickup_at->format('g:i A'),
        $r->pickup_at->isTomorrow() => 'Tomorrow · '.$r->pickup_at->format('g:i A'),
        default => $r->pickup_at->format('D, M j'),
    } : null;
@endphp
@if ($r)
    <div class="crr-stack">
        <span class="crr-person__name crr-person__name--plain">{{ $when }}</span>
        <span class="crr-person__sub">{{ $r->vehicleClass->name }} · {{ $r->number }}</span>
    </div>
@else
    <span class="crr-person__sub">—</span>
@endif
