@php /** @var \App\Models\Reservation $reservation */ use App\Support\Money; @endphp
<x-mail::message>
<img src="{{ asset('images/site/logo-email.png') }}" alt="Coastal Ride Rentals" width="180" style="display:block;margin:0 auto 16px;">

# Hi {{ $reservation->customer?->first_name }},

Here is the secure link to pay for booking **{{ $reservation->number }}** ({{ $reservation->vehicleClass->name }}, pickup {{ $reservation->pickup_at->format('D, M j · g:i A') }}).

**Balance due: {{ Money::format($reservation->balance_cents) }}**

<x-mail::button :url="$url">Pay {{ Money::format($reservation->balance_cents) }}</x-mail::button>

Card details go straight to Stripe, our payment processor; we never see or store your card number. The link works for 7 days. After that, open {{ route('manage') }} and enter your booking number.

Questions? Call or text {{ $site['phone'] }}.<br>
{{ $site['name'] }} · {{ $site['address_line1'] }}, {{ $site['address_city'] }}, {{ $site['address_region'] }} {{ $site['address_zip'] }}
</x-mail::message>
