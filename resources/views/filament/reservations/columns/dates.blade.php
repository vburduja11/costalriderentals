@php $d = (new \App\Domain\Reservations\ReservationRow($getRecord()))->dates(); @endphp
<span class="crr-stack">
    <span class="crr-person__name crr-person__name--plain">{{ $d['title'] }}</span>
    <span class="crr-person__sub">{{ $d['sub'] }}</span>
</span>
