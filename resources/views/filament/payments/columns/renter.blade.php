@php
    /** @var \App\Models\Payment $p */
    $p = $getRecord();
    $r = $p->reservation;
    $car = $r->vehicle ? $r->vehicle->make.' '.$r->vehicle->model : ($r->vehicleClass->name ?? '');
@endphp
<span class="crr-stack">
    <span class="crr-person__name">{{ $r->customer?->fullName() ?? 'Walk-in' }}</span>
    <span class="crr-person__sub">#{{ $r->number }}@if ($car) · {{ $car }}@endif</span>
</span>
