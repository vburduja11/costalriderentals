@php
    /** @var \App\Models\Inspection $i */
    $i = $getRecord();
    $r = $i->reservation;
    $tz = config('app.timezone');
    $at = ($i->completed_at ?? ($i->isReturn() ? $r->return_at : $r->pickup_at))->copy()->tz($tz);
    $label = $at->isToday() ? 'Today · '.$at->format('g:i A') : ($at->isTomorrow() ? 'Tomorrow · '.$at->format('g:i A') : $at->format('D, M j · g:i A'));
    $sub = match (true) {
        $i->isCompleted() => null,
        $i->isReturn() && $r->return_at->isPast() => 'Vehicle is late',
        ! $i->isReturn() && $r->pickup_at->isPast() => 'Due now',
        default => null,
    };
@endphp
<div class="crr-stack">
    <span class="crr-person__name crr-person__name--plain">{{ $label }}</span>
    @if ($sub)<span class="crr-person__sub">{{ $sub }}</span>@endif
</div>
