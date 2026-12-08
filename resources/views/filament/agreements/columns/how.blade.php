@php $a = $getRecord(); @endphp
<span class="crr-person__name crr-person__name--plain">{{ $a->signed_channel?->label() ?? ($a->sent_at ? 'Online' : '—') }}</span>
