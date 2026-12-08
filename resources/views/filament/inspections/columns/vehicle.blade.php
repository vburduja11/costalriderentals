@php
    /** @var \App\Models\Inspection $i */
    $i = $getRecord();
    $v = $i->vehicle ?? $i->reservation->vehicle;
    $photo = $v?->primaryPhotoUrl();
@endphp
<div class="crr-insp-car">
    <span class="crr-insp-car__img">@if ($photo)<img src="{{ $photo }}" alt="" loading="lazy">@else<x-filament::icon icon="heroicon-o-truck" class="crr-insp-car__icon" />@endif</span>
    <span class="crr-stack">
        <span class="crr-person__name">{{ $v ? $v->make.' '.$v->model : 'Car not assigned' }}</span>
        <span class="crr-person__sub">#{{ $i->reservation->number }}</span>
    </span>
</div>
