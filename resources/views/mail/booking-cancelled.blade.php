@php /** @var \App\Models\Reservation $reservation */ use App\Support\Money; $card = $reservation->payments->firstWhere('card_last4', '!=', null)?->cardLabel(); @endphp
<x-mail::message>
<img src="{{ asset('images/site/logo-email.png') }}" alt="Coastal Ride Rentals" width="180" style="display:block;margin:0 auto 16px;">

# Your booking is cancelled

Hi {{ $reservation->customer?->first_name }}, booking **{{ $reservation->number }}** ({{ $reservation->vehicleClass->name }}, {{ $reservation->pickup_at->format('M j') }} – {{ $reservation->return_at->format('M j') }}) is cancelled.

@if ($refund === null)
Our team will confirm your refund and email you once it is sent.
@elseif ($refund > 0)
**Refund: {{ Money::format($refund) }}** back to {{ $card ?? 'the card you paid with' }}. Banks usually show it within 5–10 business days after we send it.
@else
Under our cancellation terms there is no refund for this booking.
@endif

Any deposit hold on your card has been released.

Questions? Call or text {{ $site['phone'] }}.<br>
{{ $site['name'] }}
</x-mail::message>
