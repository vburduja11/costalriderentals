{{ strtoupper($m['eyebrow']) }} · #{{ $m['number'] }}

{{ $m['title'] }}

@if ($m['intro']){{ $m['intro'] }}

@endif
@foreach ($m['rows'] as $row)
{{ $row[0] }}: {{ $row[1] }}@if ($row[2] ?? null) ({{ $row[2] }})@endif

@endforeach
@if ($m['note'])

{{ $m['note'] }}
@endif
@if ($m['bullets'])

{{ $m['bulletsTitle'] }}
@foreach ($m['bullets'] as $b)
- {{ $b }}
@endforeach
@endif
@if ($m['button'])

{{ $m['button'][0] }}: {{ $m['button'][1] }}
@endif
@if ($m['closing'])

{{ $m['closing'] }}
@endif
@if (array_filter($m['documents']))

Attached: {{ collect(array_filter($m['documents']))->map->filename()->implode(', ') }}
@endif

--
{{ $business['name'] }} is operated by {{ $business['legal_name'] }} · {{ $business['address'] }} · {{ $business['phone'] }}
You get this email because you booked with us. Reply to reach a real person.
