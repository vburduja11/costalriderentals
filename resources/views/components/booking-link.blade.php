@props(['reservation'])
{{-- A booking number that opens the booking workspace (the hub for everything about the rental). --}}
<a href="{{ \App\Filament\Resources\Reservations\ReservationResource::getUrl('view', ['record' => $reservation]) }}" {{ $attributes->class('crr-booking-link') }}>#{{ $reservation->number }}</a>
