@php $c = $getRecord(); @endphp
<div class="crr-stack">
    <span class="crr-person__name crr-person__name--plain">{{ $c->phone ?: '—' }}</span>
    <span class="crr-person__sub">{{ $c->email }}</span>
</div>
