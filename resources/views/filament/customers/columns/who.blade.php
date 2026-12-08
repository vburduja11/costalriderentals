@php $c = $getRecord(); $tones = ['gold', 'teal', 'indigo', 'green', 'coral']; @endphp
<div class="crr-person">
    <span class="crr-avatar crr-tone--{{ $tones[$c->id % count($tones)] }}">{{ mb_strtoupper(mb_substr($c->first_name, 0, 1).mb_substr($c->last_name, 0, 1)) }}</span>
    <span>
        <span class="crr-person__name">{{ $c->fullName() }}</span>
        <span class="crr-person__sub">Customer since {{ $c->created_at->format('M Y') }}</span>
    </span>
</div>
