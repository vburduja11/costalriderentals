@php
    /** @var \App\Models\Agreement $a */
    $a = $getRecord();
    $r = $a->reservation;
    $when = match (true) {
        $r->status === \App\Enums\ReservationStatus::Returned || $r->status === \App\Enums\ReservationStatus::Closed => $r->checked_in_at?->isToday() ? 'Returned today' : 'Returned',
        $r->status === \App\Enums\ReservationStatus::CheckedOut => $r->checked_out_at?->isToday() ? 'Picked up today' : 'Picked up '.$r->checked_out_at?->format('M j'),
        $r->pickup_at->isToday() => 'Pickup today · '.$r->pickup_at->format('g:i A'),
        $r->pickup_at->isTomorrow() => 'Pickup tomorrow · '.$r->pickup_at->format('g:i A'),
        default => 'Pickup '.$r->pickup_at->format('M j · g:i A'),
    };
@endphp
<div class="crr-stack">
    <span class="crr-person__name">{{ $r->customer?->fullName() }}</span>
    <span class="crr-person__sub">{{ $when }}</span>
</div>
