<x-mail::message>
# New message from the website

**{{ $name }}** wrote about **{{ $topic }}**.

<x-mail::table>
| | |
|:--|:--|
| Email | {{ $email }} |
@if ($phone)
| Phone | {{ $phone }} |
@endif
@if ($reservation)
| Reservation | {{ $reservation }} |
@endif
</x-mail::table>

<x-mail::panel>
{{ $body }}
</x-mail::panel>

Reply to this email to answer {{ $name }} directly.
</x-mail::message>
