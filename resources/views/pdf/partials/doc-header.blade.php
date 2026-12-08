{{-- Doc / Header (Figma 221:1698): wordmark, document title + meta, legal business line. --}}
<table class="doc-head"><tr>
    <td>
        <div class="brand">{{ \Illuminate\Support\Str::before($business['name'] ?: 'Coastal Ride Rentals', ' Rentals') }}</div>
        <div class="brand-sub">RENTALS</div>
    </td>
    <td style="width: 300pt">
        <div class="doc-title">{{ $title }}</div>
        <div class="doc-meta">{{ $meta }}</div>
    </td>
</tr></table>
<div class="legal">Rentor: {{ $business['legal_name'] }} · {{ $business['address'] }} · {{ $business['phone'] }}@if ($business['email']) · {{ $business['email'] }}@endif</div>
