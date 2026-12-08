@php /** @var \App\Models\Reservation $r */ $r = $getRecord(); @endphp
<span class="crr-stack">
    <span class="crr-person__name crr-person__name--plain">#{{ $r->number }}</span>
    <span class="crr-person__sub">{{ match ($r->source->value) { 'phone' => 'By phone', 'walk_in' => 'Walk-in', default => 'Booked' } }} {{ $r->created_at->format('M j') }}</span>
</span>
