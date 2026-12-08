@php /** @var \App\Models\Reservation $reservation */ @endphp
<x-mail::message>
<img src="{{ asset('images/site/logo-email.png') }}" alt="Coastal Ride Rentals" width="180" style="display:block;margin:0 auto 16px;">

# Your code is {{ $code }}

Hi {{ $reservation->customer?->first_name }}, enter this code to open booking **{{ $reservation->number }}**. It works for {{ $minutes }} minutes.

Or open your booking straight from this email (the link works for {{ $days }} days):

<x-mail::button :url="$url">Manage my booking</x-mail::button>

Didn't ask for this? You can ignore this email; nobody can open your booking without the code or this link.

{{ $site['name'] }} · Call or text {{ $site['phone'] }}
</x-mail::message>
