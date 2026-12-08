<x-mail::message>
<img src="{{ asset('images/site/logo-email.png') }}" alt="{{ $site['name'] }}" width="180" style="display:block;margin:0 auto 24px">

@if ($office)
# Office copy · {{ $agreement->number }}

Signed agreement for reservation **#{{ $reservation->number }}**, renter **{{ $reservation->customer?->fullName() }}**{{ $reservation->vehicle ? ', '.$reservation->vehicle->plate : '' }}.
@if ($stage === 'pickup')
The car was handed over. The PDF includes the pickup photos, mileage and fuel.
@elseif ($stage === 'return')
The car is back. This final copy adds the return photos, mileage and fuel.
@endif
Keep this email for your records. The same PDF is under Agreements in the admin.

<x-mail::button :url="\App\Filament\Resources\Reservations\ReservationResource::getUrl('view', ['record' => $reservation])">
Open booking #{{ $reservation->number }}
</x-mail::button>
@else
# Your rental agreement

Hi {{ $reservation->customer?->first_name }}, here is your signed rental agreement **{{ $agreement->number }}** for reservation **#{{ $reservation->number }}**.
@if ($stage === 'pickup')
It includes the photos, mileage and fuel we recorded together at pickup. Keep it with you while you have the car.
@elseif ($stage === 'return')
This is your final copy, with the car's condition at pickup and at return.
@else
Keep it with you while you have the car.
@endif

Questions? Call or text {{ $site['phone'] }}.

Thanks,<br>
{{ $site['name'] }}
@endif
</x-mail::message>
