@php
    /** @var \App\Models\Inspection $inspection */
    $v = $vehicle;
    $r = $inspection->reservation;
    $done = $inspection->isCompleted();
    $at = $inspection->completed_at ?? $inspection->started_at ?? now();
    $mark = fn ($res, string $want) => $res?->result === $want ? '■' : '□';
    $money = fn (?int $c) => $c ? \App\Support\Money::format($c) : '—';
    $byView = collect(['left' => 'Left side', 'right' => 'Right side', 'front' => 'Front', 'rear' => 'Rear', 'top' => 'Top']);
    // The same logo as the booking and money PDFs (Figma Documents & PDFs 02).
    $logo = is_file(public_path('images/site/logo-email.png')) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/site/logo-email.png'))) : null;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Vehicle inspection {{ $r->number }}</title>
    @include('pdf.partials.styles')
    <style>
        .box { width: 24pt; text-align: center; }
        .checks td { border-bottom: .4pt solid #e3ebf2; padding: 1.6pt 2pt; }
        .cond th { font-size: 6pt; text-transform: uppercase; color: #5b6b82; border-bottom: .6pt solid #cfe3e8; }
        .cond td { border-bottom: .4pt solid #e3ebf2; padding: 1.6pt 2pt; }
        .thumbs td { width: 25%; padding: 2pt; text-align: center; font-size: 6.4pt; color: #5b6b82; }
        .thumbs img { width: 118pt; height: 76pt; }
        .flag { color: #b42318; font-weight: bold; }
        .switch span { display: inline-block; padding: 1pt 6pt; border: .6pt solid #cfe3e8; border-radius: 3pt; margin-right: 3pt; }
        .switch .on { background: #00798a; color: #fff; border-color: #00798a; }
    </style>
</head>
<body>
@unless ($done)<div class="draft">NOT FINISHED</div>@endunless

<div class="footer">
    {{ $r->number }} · {{ $inspection->type->paperLabel() }} · {{ $business['legal_name'] }}
    @if ($done) · Finished {{ $inspection->completed_at->tz($tz)->format('M j, Y g:i A T') }} by {{ $staffSignature?->signer_name }} · Signature record hash {{ $renterSignature?->document_hash }}@endif
</div>

<div class="header">
    <table><tr>
        <td>
            @if ($logo)<img src="{{ $logo }}" alt="{{ $business['name'] ?: 'Coastal Ride Rentals' }}" style="height: 30pt; margin-bottom: 6pt"><br>@endif
            <h1>Vehicle inspection</h1>
            <p class="muted">{{ $business['legal_name'] }} · {{ $business['address'] }} · {{ $business['phone'] }}</p>
        </td>
        <td class="doc-no" style="width: 170pt">
            Reservation #{{ $r->number }}
            <div class="switch" style="margin-top: 5pt"><span @class(['on' => ! $inspection->isReturn()])>Initial</span><span @class(['on' => $inspection->isReturn()])>Termination</span></div>
        </td>
    </tr></table>
</div>

<h2>Inspection</h2>
<table class="grid">
    <tr>
        <td><span class="lbl">Type</span>{{ $inspection->type->paperLabel() }}</td>
        <td><span class="lbl">Date</span>{{ $at->tz($tz)->format('D, M j, Y · g:i A') }}</td>
        <td><span class="lbl">Mileage</span>{{ $inspection->odometer !== null ? number_format($inspection->odometer) : '—' }}</td>
    </tr>
    <tr>
        <td><span class="lbl">Renter</span>{{ $r->customer?->fullName() }}</td>
        <td><span class="lbl">Fuel</span>{{ \App\Models\Inspection::fuelLabel($inspection->fuel_eighths, true) }}</td>
        <td><span class="lbl">Inspected by</span>{{ $inspection->performer?->name ?? '—' }}</td>
    </tr>
</table>

<h2>Vehicle</h2>
<table class="grid">
    <tr>
        <td><span class="lbl">Year</span>{{ $v?->year }}</td>
        <td><span class="lbl">Make</span>{{ $v?->make }}</td>
        <td><span class="lbl">Model</span>{{ $v?->model }}</td>
    </tr>
    <tr>
        <td><span class="lbl">Color</span>{{ $v?->color }}</td>
        <td><span class="lbl">Body type</span>{{ $v?->body_type ?? $v?->vehicleClass?->name }}</td>
        <td><span class="lbl">VIN</span>{{ $v ? '•••••••••••'.substr($v->vin, -6) : '—' }}</td>
    </tr>
    <tr>
        <td><span class="lbl">Unit</span>{{ $v?->unit_number }}</td>
        <td><span class="lbl">Plate</span>{{ $v?->plate }}</td>
        <td></td>
    </tr>
</table>

@if ($compare)
    <h2>Compared with pickup</h2>
    <table class="grid">
        <tr>
            <td><span class="lbl">Odometer out</span>{{ $compare['miles']['out'] !== null ? number_format($compare['miles']['out']) : '—' }}</td>
            <td><span class="lbl">Odometer in</span>{{ $compare['miles']['in'] !== null ? number_format($compare['miles']['in']) : '—' }}</td>
            <td><span class="lbl">Miles driven</span>{{ $compare['miles']['driven'] !== null ? number_format($compare['miles']['driven']) : '—' }}
                · <span class="lbl">allowed</span>@if ($compare['miles']['allowed'] !== null){{ number_format($compare['miles']['allowed']) }} @endif @unless ($milesApproved)<span class="tag">Needs client approval</span>@endunless</td>
        </tr>
        <tr>
            <td><span class="lbl">Fuel out</span>{{ \App\Models\Inspection::fuelLabel($compare['fuel']['out'], true) }}</td>
            <td><span class="lbl">Fuel in</span>{{ \App\Models\Inspection::fuelLabel($compare['fuel']['in'], true) }}</td>
            <td><span class="lbl">New damage</span>{{ $inspection->newDamages()->count() ?: 'None' }}</td>
        </tr>
    </table>
@endif

<table><tr>
    <td style="width: 50%; padding-right: 8pt">
        <h2>Safety and mechanical checklist</h2>
        <table class="checks">
            <tr class="muted"><td></td><td class="box">OK</td><td class="box">Fix</td><td class="box">N/A</td></tr>
            @foreach ($checks as $c)
                <tr><td>{{ $c['label'] }}</td><td class="box">{{ $mark($c['result'], 'ok') }}</td><td class="box">{{ $mark($c['result'], 'issue') }}</td><td class="box">{{ $mark($c['result'], 'na') }}</td></tr>
            @endforeach
        </table>
        @if ($inspection->all_good)<p class="ok" style="margin-top:3pt">“Yes, all good” chosen on the iPad.</p>@endif
    </td>
    <td style="width: 50%">
        <h2>Damage diagram</h2>
        <table class="checks">
            @foreach ($byView as $key => $label)
                @php $marks = $damages->filter(fn ($d) => $d['damage']->view === $key); @endphp
                @continue($key === 'top' && $marks->isEmpty())
                <tr><td style="width: 60pt" class="strong">{{ $label }}</td><td>
                    @forelse ($marks as $m)
                        <div @class(['flag' => $m['damage']->is_new])>{{ $m['damage']->is_new ? 'NEW · ' : '' }}{{ $m['damage']->summary() }}@if ($m['damage']->charge_cents) · {{ $money($m['damage']->charge_cents) }}@endif</div>
                    @empty
                        <span class="muted">No marks</span>
                    @endforelse
                </td></tr>
            @endforeach
        </table>
        @if ($damages->contains(fn ($d) => $d['src']))
            <table class="thumbs" style="margin-top: 4pt"><tr>
                @foreach ($damages->filter(fn ($d) => $d['src'])->take(4) as $m)
                    <td><img src="{{ $m['src'] }}" style="width: 58pt; height: 40pt" alt=""><br>{{ $m['damage']->type->label() }}</td>
                @endforeach
            </tr></table>
        @endif
    </td>
</tr></table>

<div class="page-break"></div>

<h2>Vehicle condition</h2>
<table class="cond">
    <tr><th style="width: 30%">Area</th><th class="box">Good</th><th class="box">Fair</th><th class="box">Poor</th><th>Remarks</th><th class="right" style="width: 64pt">Cost to fix</th></tr>
    @foreach ($conditions as $c)
        <tr>
            <td>{{ $c['label'] }}</td>
            <td class="box">{{ $mark($c['result'], 'good') }}</td><td class="box">{{ $mark($c['result'], 'fair') }}</td><td class="box">{{ $mark($c['result'], 'poor') }}</td>
            <td>{{ $c['result']?->remarks }}</td>
            <td class="right">{{ $money($c['result']?->recondition_cents) }}</td>
        </tr>
    @endforeach
    <tr class="strong"><td colspan="5">Total reconditioning costs</td><td class="right">{{ \App\Support\Money::format($inspection->reconditioning_cents) }}</td></tr>
</table>

<h2>Photos ({{ $walkaround->whereNotNull('src')->count() }} of 8)</h2>
<table class="thumbs">
    @foreach ($walkaround->chunk(4) as $row)
        <tr>
            @foreach ($row as $p)
                <td>
                    @if ($p['src'])<img src="{{ $p['src'] }}" alt="">@else<div style="height: 80pt; border: .6pt dashed #c9d5e1"></div>@endif
                    <br>{{ $p['label'] }}@if ($p['compare'] === 'new_damage') · <span class="flag">new damage</span>@elseif ($p['compare'] === 'same') · same as pickup @endif
                </td>
            @endforeach
        </tr>
    @endforeach
</table>

<h2>Sign-off</h2>
<p>We acknowledge the vehicle condition as shown on this form. “{{ \App\Domain\Inspections\Actions\CompleteInspection::CONSENT }}”</p>
<table><tr>
    <td style="width: 50%; padding-right: 12pt">
        <div class="sig-box">@if ($renterSignatureImage)<img src="{{ $renterSignatureImage }}" alt="">@endif</div>
        <span class="lbl">Customer signature</span> {{ $renterSignature?->signer_name ?? 'Not signed yet' }}
        @if ($renterSignature) · {{ $renterSignature->signed_at->tz($tz)->format('M j, Y g:i A') }} · {{ $renterSignature->channel->label() }}@endif
    </td>
    <td style="width: 50%">
        <div class="sig-box"><div style="padding-top: 38pt; font-size: 12pt">{{ $staffSignature?->signer_name }}</div></div>
        <span class="lbl">Authorized dealer signature</span> {{ $staffSignature ? 'signed in as '.$staffSignature->signer_name.' · '.$staffSignature->signed_at->tz($tz)->format('M j, Y g:i A') : 'Not signed yet' }}
    </td>
</tr></table>
</body>
</html>
