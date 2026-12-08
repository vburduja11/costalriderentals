@php /** @var \App\Models\Reservation $r */ $r = $getRecord(); $v = $r->vehicle; $photo = $v?->primaryPhotoUrl() ?? $r->vehicleClass->photoUrl(); @endphp
<div class="crr-insp-car">
    <span class="crr-insp-car__img">@if ($photo)<img src="{{ $photo }}" alt="" loading="lazy">@else<x-filament::icon icon="heroicon-o-truck" class="crr-insp-car__icon" />@endif</span>
    <span class="crr-stack">
        <span class="crr-person__name">{{ $v ? $v->make.' '.$v->model : $r->vehicleClass->name }}</span>
        <span class="crr-person__sub">{{ $v ? $r->vehicleClass->name.' · '.$v->unit_number : 'Car not assigned' }}</span>
    </span>
</div>
