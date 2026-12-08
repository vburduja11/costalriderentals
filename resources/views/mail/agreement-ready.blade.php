<x-mail::message>
<img src="{{ asset('images/site/logo-email.png') }}" alt="{{ $site['name'] }}" width="180" style="display:block;margin:0 auto 24px">

# Your rental agreement is ready, {{ $reservation->customer?->first_name }}

Sign it now and pickup is quicker. It takes about two minutes: read each section, add your initials, and sign with your finger or mouse.

<x-mail::panel>
**Reservation #{{ $reservation->number }}** · {{ $reservation->vehicleClass->name }}<br>
Pickup {{ $reservation->pickup_at->timezone(config('app.timezone'))->format('D, M j \a\t g:i A') }}
</x-mail::panel>

<x-mail::button :url="$url">Read and sign</x-mail::button>

This link works until the day after pickup. You can also sign at the counter when you arrive.

Questions? Call or text {{ $site['phone'] }}.

Thanks,<br>
{{ $site['name'] }}
</x-mail::message>
