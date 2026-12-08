<x-mail::message>
<img src="{{ asset('images/site/logo-email.png') }}" alt="{{ $site['name'] }}" width="180" style="display:block;margin:0 auto 24px">

# Your rental agreement

Hi {{ $reservation->customer?->first_name }}, here is your signed rental agreement **{{ $agreement->number }}** for reservation **#{{ $reservation->number }}**. Keep it with you while you have the car.

Questions? Call or text {{ $site['phone'] }}.

Thanks,<br>
{{ $site['name'] }}
</x-mail::message>
