@php /** @var \App\Models\Reservation $r */ $r = $getRecord(); $c = $r->customer; $tones = ['gold', 'teal', 'indigo', 'green', 'coral']; @endphp
<div class="crr-person">
    @if ($c)
        <span class="crr-avatar crr-tone--{{ $tones[$c->id % count($tones)] }}">{{ mb_strtoupper(mb_substr($c->first_name, 0, 1).mb_substr($c->last_name, 0, 1)) }}</span>
    @endif
    <span>
        <span class="crr-person__name">{{ $c?->fullName() ?? 'No renter' }}</span>
        <span class="crr-person__sub">{{ $c?->phone ?? $c?->email }}</span>
    </span>
</div>
