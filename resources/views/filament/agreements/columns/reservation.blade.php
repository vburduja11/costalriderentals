@php $r = $getRecord()->reservation; @endphp
<div class="crr-stack">
    <span class="crr-person__name crr-person__name--plain">#{{ $r->number }}</span>
    <span class="crr-person__sub">{{ $r->vehicle ? $r->vehicle->make.' '.$r->vehicle->model : $r->vehicleClass->name }} · {{ $r->pickup_at->format('M j') }}–{{ $r->return_at->format($r->return_at->isSameMonth($r->pickup_at) ? 'j' : 'M j') }}</span>
</div>
