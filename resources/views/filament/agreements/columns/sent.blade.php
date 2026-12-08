@php $a = $getRecord(); @endphp
<span class="crr-person__name crr-person__name--plain">
    @if ($a->sent_at){{ $a->sent_at->format('M j') }} · Email
    @elseif ($a->signed_channel === \App\Enums\SignatureChannel::IpadCounter)At counter
    @else Not sent @endif
</span>
