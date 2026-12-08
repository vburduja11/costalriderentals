@php $m = (new \App\Domain\Reservations\ReservationRow($getRecord()))->money(); @endphp
<span class="crr-stack">
    <span class="crr-pay-amount">{{ $m['title'] }}</span>
    @if ($m['sub'])<span class="crr-person__sub">{{ $m['sub'] }}</span>@endif
</span>
