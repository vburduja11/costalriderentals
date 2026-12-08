@php /** @var \App\Models\Document $doc */ $doc = $getRecord(); $r = $doc->reservation; @endphp
<div class="crr-stack">
    @if ($r)
        <span class="crr-person__name crr-person__name--plain"><x-booking-link :reservation="$r" /></span>
        <span class="crr-person__sub">{{ $r->customer?->fullName() ?? 'No renter' }}</span>
    @else
        <span class="crr-person__sub">—</span>
    @endif
</div>
