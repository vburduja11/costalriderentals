@php use App\Enums\DriverApprovalStatus as S; @endphp
<x-mail::message>
<img src="{{ asset('images/site/logo-email.png') }}" alt="{{ $site['name'] }}" width="180" style="display:block;margin:0 auto 24px">

@switch($driver->approval_status)
@case(S::Approved)
# {{ $driver->first_name }} is approved to drive

Good news — we checked {{ $driver->fullName() }}’s driver’s license and they’re approved for @if($reservation) reservation **{{ $reservation->number }}** ({{ $reservation->vehicleClass->name }}, pickup {{ $reservation->pickup_at->timezone(config('app.timezone'))->format('D, M j \a\t g:i A') }})@else your rental @endif.

At pickup, please bring the **physical license** so we can compare it with the photo.
@break
@case(S::NeedsNewPhoto)
# We need a new license photo

We couldn’t complete the check for {{ $driver->fullName() }}:

<x-mail::panel>
{{ $driver->rejection_reason }}
</x-mail::panel>

Please reply to this email or call or text {{ $site['phone'] }} and we’ll help you send a clearer photo before pickup.
@break
@default
# About {{ $driver->first_name }}’s driver check

We’re sorry — {{ $driver->fullName() }} can’t be approved as a driver for this rental.

<x-mail::panel>
{{ $driver->rejection_reason }}
</x-mail::panel>

Our team will contact you about the next steps for your booking. Questions? Call or text {{ $site['phone'] }}.
@endswitch

@if ($url)
<x-mail::button :url="$url">View your booking</x-mail::button>
@endif

Thanks,<br>
{{ $site['name'] }}
</x-mail::message>
