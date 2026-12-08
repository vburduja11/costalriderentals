@php /** @var \App\Models\Reservation $reservation */ /** @var \App\Models\Payment|null $payment */ use App\Support\Money; @endphp
<x-mail::message>
<img src="{{ asset('images/site/logo-email.png') }}" alt="Coastal Ride Rentals" width="180" style="display:block;margin:0 auto 16px;">

# See you on the coast, {{ $reservation->customer?->first_name }}!

Your booking **{{ $reservation->number }}** is confirmed.

**{{ $reservation->vehicleClass->name }}**<br>
Pickup: {{ $reservation->pickup_at->format('D, M j · g:i A') }}<br>
Return: {{ $reservation->return_at->format('D, M j · g:i A') }}<br>
Place: {{ $reservation->pickupPlace?->name ?? $site['address_line1'] }}

<x-mail::table>
| | |
|:--|--:|
@foreach ($reservation->lines as $line)
| {{ $line->description }} | {{ Money::format($line->amount_cents) }} |
@endforeach
| **Rental total** | **{{ Money::format($reservation->total_cents) }}** |
@if ($payment)
| Paid today ({{ $payment->cardLabel() ?? 'card' }}) | {{ Money::format($payment->captured_cents) }} |
@endif
@if ($reservation->balance_cents > 0)
| Balance due before pickup | {{ Money::format($reservation->balance_cents) }} |
@endif
</x-mail::table>

@if ($payment)
Receipt {{ $payment->receipt_number }} · {{ $payment->paid_at?->format('M j, Y g:i A') }}
@else
Pay the balance online any time with [Manage your booking]({{ $manageUrl }}), or at the counter when you pick up.
@endif

@if ($reservation->deposit_cents > 0)
A refundable security deposit of {{ Money::format($reservation->deposit_cents) }} is separate from your rental charges and is held on your card as set out in your rental agreement.
@endif

Please bring the driver's license for every driver and the card you paid with.

<x-mail::button :url="$url">View your booking</x-mail::button>

Need to change dates, add a driver or extras, pay a balance or cancel? [Manage your booking]({{ $manageUrl }}) (link works for 7 days; after that, use {{ route('manage') }} with your booking number).

Questions? Call or text {{ $site['phone'] }}.<br>
{{ $site['name'] }} · {{ $site['address_line1'] }}, {{ $site['address_city'] }}, {{ $site['address_region'] }} {{ $site['address_zip'] }}
</x-mail::message>
