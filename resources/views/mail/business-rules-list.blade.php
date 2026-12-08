<x-mail::message>
# Your business rules

Each rule below shows up in bookings, agreements and payments once you decide it. Until then the website and the agreement show “Needs client approval”.

@foreach ($groups as $group)
## {{ $group['label'] }}

<x-mail::table>
| # | Rule | Status |
|:--|:-----|:-------|
@foreach ($group['rules'] as $rule)
| {{ $rule['number'] }} | **{{ $rule['title'] }}**<br>{{ $rule['question'] }} | {{ $rule['status'] }} |
@endforeach
</x-mail::table>
@endforeach

<x-mail::button :url="$url">
Open the rules
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
