@php
    /** @var \App\Models\Agreement $agreement */
    /** @var array<string, mixed> $data */
    /** @var array<string, mixed> $terms */
    $b = $data['business'];
    $r = $data['renter'];
    $c = $data['contact'];
    $ins = $data['insurance'];
    $v = $data['vehicle'];
    $t = $data['trip'];
    $m = $data['mileage'];
    $ch = $data['charges'];
    $card = $data['card'];
    $signed = $agreement->isSigned();
    $fmt = fn ($at) => $at ? $at->tz($tz)->format('M j, Y g:i A T') : null;
    $verified = fn (bool $ok) => $ok ? '<span class="ok">✓ Verified</span>' : '';
    $cell = fn (string $label, $value, string $extra = '') => '<span class="lbl">'.e($label).' '.$extra.'</span> '.e(($value === null || $value === '') ? '—' : $value);
    $termsByPage = [$terms['terms']]; // one flowing section, like page 2 of the paper form
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Rental agreement {{ $data['number'] }}</title>
    @include('pdf.partials.styles')
</head>
<body>
@unless ($signed)<div class="draft">NOT SIGNED</div>@endunless

{{-- Doc / Footer: content hash and signature details on every page --}}
<div class="footer">
    <table><tr>
        <td>
            {{ $data['number'] }} · version {{ $agreement->version }} · {{ $b['legal_name'] }}
            @if ($signed)
                · Signed by {{ $renterSignature?->signer_name }} on {{ $fmt($agreement->signed_at) }} ({{ $agreement->signed_channel?->label() }})
                <br>Content hash (SHA-256): {{ $agreement->content_hash }}
            @else
                · Not signed yet: details can still change.
            @endif
        </td>
        <td style="width: 70pt"></td>
    </tr></table>
</div>

{{-- ── Page 1: details and charges ─────────────────────────── --}}
<div class="header">
    <table><tr>
        <td>
            <h1>{{ $b['name'] }}</h1>
            <p class="muted">Rentor: {{ $b['legal_name'] }} · {{ $b['address'] }} · {{ $b['phone'] }}@if ($b['email']) · {{ $b['email'] }}@endif</p>
        </td>
        <td class="doc-no" style="width: 150pt">
            RENTAL AGREEMENT<br>No. {{ $data['number'] }}<br>
            <span class="muted">Reservation #{{ $data['reservation_number'] }}</span><br>
            No driver under <x-agreement.value :v="$data['min_age']" pdf />
        </td>
    </tr></table>
</div>

<table><tr>
<td style="width: 52%; padding-right: 10pt">
    <h2>Renter</h2>
    <table class="grid">
        <tr><td>{!! $cell('First name', $r['first_name'], $verified($r['verified'])) !!}</td><td>{!! $cell('Last name', $r['last_name'], $verified($r['verified'])) !!}</td></tr>
        <tr><td colspan="2">{!! $cell('Home address', $r['address']) !!}</td></tr>
        <tr><td>{!! $cell('City', $r['city']) !!}</td><td>{!! $cell('State', $r['state']) !!} &nbsp; {!! $cell('ZIP', $r['zip']) !!}</td></tr>
        <tr><td>{!! $cell('Home phone', $r['phone']) !!}</td><td>{!! $cell('Date of birth', trim(($r['dob'] ?? '').(! empty($r['age_note']) ? ' · '.$r['age_note'] : ''), ' ·'), $verified($r['verified'])) !!}</td></tr>
        <tr><td>{!! $cell('Driver’s license #', $r['license'], $verified($r['verified'])) !!}</td><td>{!! $cell('License state', $r['license_state']) !!} &nbsp; {!! $cell('Expires', $r['license_expires']) !!}</td></tr>
    </table>

    <h2>Local contact, employer, referral</h2>
    <table class="grid">
        <tr><td>{!! $cell('Local contact', $c['local_contact']) !!}</td><td>{!! $cell('Contact phone', $c['local_contact_phone']) !!}</td></tr>
        <tr><td>{!! $cell('Employer', $c['employer']) !!}</td><td>{!! $cell('Position', $c['position']) !!}</td></tr>
        <tr><td>{!! $cell('Employer address', $c['employer_address']) !!}</td><td>{!! $cell('Employer phone', $c['employer_phone']) !!}</td></tr>
        <tr><td colspan="2">{!! $cell('Referred by', $c['referred_by']) !!}</td></tr>
    </table>

    <h2>Vehicle</h2>
    <table class="grid">
        <tr><td>{!! $cell('Vehicle # (unit)', $v['unit'] ?? 'Assigned at pickup') !!}</td><td>{!! $cell('License plate', $v['plate'] ?? null) !!}</td></tr>
        <tr><td colspan="2">{!! $cell('VIN', $v['vin'] ?? null) !!}</td></tr>
        <tr><td>{!! $cell('Year / make', $v['year_make'] ?? null) !!}</td><td>{!! $cell('Model / color', $v['model_color'] ?? null) !!}</td></tr>
        <tr><td colspan="2">{!! $cell('Max payload', $v['max_payload'] ?? null) !!}</td></tr>
    </table>

    <h2>Trip, mileage and fuel</h2>
    <table class="grid">
        <tr><td colspan="2">{!! $cell('Date and time out', $t['out']) !!}</td></tr>
        <tr><td colspan="2">{!! $cell('Date due (contract expires)', $t['due']) !!}</td></tr>
        <tr><td>{!! $cell('Odometer out', $m['odometer_out'] ?? 'At pickup') !!}</td><td>{!! $cell('Odometer in', $m['odometer_in'] ?? 'At return') !!}</td></tr>
        <tr><td>{!! $cell('Miles driven', $m['driven'] ?? 'At return') !!}</td><td><span class="lbl">Miles allowed</span><x-agreement.value :v="$m['allowed']" pdf /></td></tr>
        <tr><td>{!! $cell('Chargeable miles', $m['chargeable'] ?? 'At return') !!}</td><td><span class="lbl">Per extra mile</span><x-agreement.value :v="$m['overage_per_mile']" pdf /></td></tr>
        <tr><td>{!! $cell('Fuel out (E ¼ ½ ¾ F)', $data['fuel']['out'] ?? 'At pickup') !!}</td><td>{!! $cell('Fuel in', $data['fuel']['in'] ?? 'At return') !!}</td></tr>
        <tr><td colspan="2"><span class="lbl">Rental length</span>{{ $t['days'] }} {{ str('day')->plural($t['days']) }} · longest allowed: <x-agreement.value :v="$t['max_days']" pdf /> days</td></tr>
    </table>
    <div class="warn">{{ $terms['estimate_note'] }} A rental can never go past the longest rental length above.</div>
</td>
<td style="width: 48%">
    <h2>Charges</h2>
    <p class="muted">Rates do not include fuel.</p>
    <table class="charges">
        <tr><td>{{ $ch['rental'] }}</td><td class="right">{{ $ch['rental_amount'] }}</td></tr>
        <tr><td>Additional drivers</td><td class="right">{{ $ch['additional_drivers'] }}</td></tr>
        <tr><td>Government daily surcharge</td><td class="right"><x-agreement.value :v="$ch['surcharge']" pdf empty="None" /></td></tr>
        <tr><td>Extras</td><td class="right"><x-agreement.value :v="$ch['extras']" pdf /></td></tr>
        @foreach ($ch['lines'] as $line)
            <tr><td class="muted">&nbsp;&nbsp;{{ $line['label'] }}</td><td class="right muted">{{ $line['amount'] }}</td></tr>
        @endforeach
        <tr><td>Mileage overage</td><td class="right">{{ $ch['mileage_overage'] }}</td></tr>
        <tr><td>Fuel charge</td><td class="right"><x-agreement.value :v="$ch['fuel_per']" pdf /></td></tr>
        <tr><td class="strong">Subtotal</td><td class="right strong">{{ $ch['subtotal'] }}</td></tr>
        <tr><td>Sales tax</td><td class="right"><x-agreement.value :v="$ch['tax']" pdf /></td></tr>
        <tr><td>Less credits</td><td class="right">{{ $ch['credits'] }}</td></tr>
        <tr><td>Other charges (tolls, tickets, cleaning)</td><td class="right">{{ $ch['other'] }}</td></tr>
        <tr class="total"><td>Total charges</td><td class="right">{{ $ch['total'] }}</td></tr>
        <tr><td>Less deposit (hold)</td><td class="right"><x-agreement.value :v="$ch['deposit']" pdf /></td></tr>
        <tr><td>Paid</td><td class="right">− {{ $ch['paid'] }}</td></tr>
        <tr class="total"><td>Balance due</td><td class="right">{{ $ch['balance'] }}</td></tr>
        <tr><td>Cash refund · renter initials</td><td class="right">{{ $ch['cash_refund'] }}</td></tr>
    </table>

    <h2>Payment card</h2>
    @if ($card)
        <table class="grid"><tr>
            <td>{!! $cell('Card', $card['brand']) !!}</td><td>{!! $cell('No.', $card['last4']) !!}</td><td>{!! $cell('Exp.', $card['expires']) !!}</td>
        </tr></table>
    @else
        <p class="muted">No card on file yet.</p>
    @endif

    <h2>Renter’s own insurance</h2>
    <table class="grid">
        <tr><td>{!! $cell('Provider', $ins['company']) !!}</td><td>{!! $cell('Policy #', $ins['policy']) !!}</td><td>{!! $cell('Expires', $ins['expires'] ?? null) !!}</td></tr>
    </table>
    <div class="note">{{ $terms['florida_note'] }}</div>

    <h2>Additional drivers</h2>
    @if ($data['drivers'] === [])
        <p class="strong">NONE — only the renter may drive.</p>
    @else
        <table class="grid">
            @foreach ($data['drivers'] as $d)
                <tr><td colspan="2">{!! $cell('Name', $d['name'], $verified($d['verified'])) !!} · DOB {{ $d['dob'] ?? '—' }}</td></tr>
                <tr><td>{!! $cell('License #', $d['license']) !!}</td><td>{!! $cell('Expires', $d['expires']) !!}</td></tr>
            @endforeach
        </table>
    @endif
    <p class="muted">Fee for each extra driver: <x-agreement.value :v="$data['additional_driver_fee']" pdf /></p>

    <h2>Extension</h2>
    <table class="grid">
        <tr><td>{!! $cell('Extend to', $data['extension']['to'] ?? null) !!}</td><td>{!! $cell('Extra deposit', $data['extension']['deposit'] ?? null) !!}</td></tr>
        <tr><td>{!! $cell('Date', $data['extension']['date'] ?? null) !!}</td><td>{!! $cell('Initials', $data['extension']['initials'] ?? null) !!}</td></tr>
    </table>
</td>
</tr></table>

<div class="page-break"></div>

{{-- ── Pages 2 and 3: terms 1–4 and 5–10, each initialed ───────────── --}}
@foreach ($termsByPage as $i => $pageTerms)
    <div class="header">
        <table><tr>
            <td><h1>Terms and conditions</h1><p class="muted">Rentor hereby rents to the Rentee identified on page 1 the vehicle described, subject to all the terms and provisions of this Agreement. The renter initials each section.</p></td>
            <td class="doc-no" style="width: 150pt">No. {{ $data['number'] }}</td>
        </tr></table>
    </div>
    @foreach ($pageTerms as $term)
        @php $mark = $initials->get('term_'.$term['number']); @endphp
        <div class="term">
            <table><tr>
                <td>
                    <h3>{{ $term['number'] }}. {{ $term['title'] }}</h3>
                    <div class="term-body">{{ $term['body'] }}</div>
                    @if ($term['pending'])<p style="margin-top: 3pt"><span class="tag">Policy pending: exact wording</span></p>@endif
                </td>
                <td style="width: 70pt">
                    <div class="initial-box">
                        <span class="lbl lbl-block">Initials</span>
                        <span class="v">{{ $mark ? $initialsText : ' ' }}</span>
                        @if ($mark)<br><span class="muted" style="font-size: 6pt">{{ $mark->initialed_at->tz($tz)->format('M j g:i A') }}</span>@endif
                    </div>
                </td>
            </tr></table>
        </div>
    @endforeach
    @if ($i === 0 && ! $agreement->template->isApproved())
        <p><span class="tag">Needs client approval</span> <span class="muted">The owner has not approved this version of the terms yet.</span></p>
    @endif
    <div class="page-break"></div>
@endforeach

{{-- ── Page 4: sign-off ───────────────────────────────────── --}}
<div class="header">
    <table><tr>
        <td><h1>Sign-off</h1><p class="muted">{{ $b['legal_name'] }} · {{ $b['address'] }}</p></td>
        <td class="doc-no" style="width: 150pt">No. {{ $data['number'] }}</td>
    </tr></table>
</div>

<h2>Warnings and renter acknowledgements</h2>
<table>
    @foreach ($terms['acknowledgements'] as $ack)
        @php [$key, $text] = [$ack['key'], $ack['text']]; $mark = $initials->get($key); @endphp
        <tr>
            <td style="width: 16pt; font-size: 11pt">{{ $mark ? '☒' : '☐' }}</td>
            <td>{{ $text }}</td>
            <td style="width: 70pt" class="right muted">{{ $mark ? $initialsText.' · '.$mark->initialed_at->tz($tz)->format('g:i A') : '' }}</td>
        </tr>
    @endforeach
</table>

<table style="margin-top: 14pt">
    <tr>
        <td style="width: 50%; padding-right: 16pt">
            <div class="sig-box" style="margin-bottom: 2pt">@if ($renterSignatureImage)<img src="{{ $renterSignatureImage }}" alt="Renter signature">@endif</div>
            <span class="lbl lbl-block">Renter signature</span>
            {{ $renterSignature?->signer_name ?? trim(($r['first_name'] ?? '').' '.($r['last_name'] ?? '')) }}
            @if ($renterSignature)<br><span class="muted">{{ $fmt($renterSignature->signed_at) }} · {{ $renterSignature->channel->label() }}</span>@endif
        </td>
        <td style="width: 50%">
            <div class="sig-box" style="height: 26pt; padding-top: 36pt; margin-bottom: 2pt; font-size: 12pt">{{ $clerkSignature?->signer_name }}</div>
            <span class="lbl lbl-block">Rental clerk signature</span>
            @if ($clerkSignature)<span class="muted">Signed in as staff · {{ $fmt($clerkSignature->signed_at) }}</span>@else<span class="muted">Added at pickup</span>@endif
        </td>
    </tr>
</table>

<table class="grid" style="margin-top: 12pt"><tr>
    <td>{!! $cell('Checked out by', $data['signoff']['checked_out_by'] ?? $clerkSignature?->signer_name) !!}</td>
    <td>{!! $cell('Checked in by', $data['signoff']['checked_in_by'] ?? 'At return') !!}</td>
</tr></table>

<div class="alert">{{ $terms['law_enforcement_notice'] }} {{ $b['legal_name'] }}: {{ $b['phone'] }}.</div>

<h2>Electronic signature record</h2>
@if ($renterSignature)
    <table class="grid">
        <tr>
            <td>{!! $cell('Signed', $fmt($renterSignature->signed_at)) !!}</td>
            <td>{!! $cell('How', $renterSignature->channel->label().($renterSignature->device_label ? ' · '.$renterSignature->device_label : '')) !!}</td>
            <td>{!! $cell('IP address', $renterSignature->ip) !!}</td>
        </tr>
        <tr><td colspan="3">{!! $cell('Consent shown', $renterSignature->consent_text) !!}</td></tr>
        <tr><td colspan="3">{!! $cell('Content hash (SHA-256)', $agreement->content_hash) !!}</td></tr>
    </table>
@else
    <p class="muted">Not signed yet.</p>
@endif
@if ($handover !== [])
    <div class="page-break"></div>
    <div class="header">
        <table><tr>
            <td><h1>Vehicle handover</h1><p class="muted">{{ $data['vehicle']['year_make'] ?? '' }} {{ $data['vehicle']['model_color'] ?? '' }} · Plate {{ $data['vehicle']['plate'] ?? '—' }} · Reservation #{{ $data['reservation_number'] }}</p></td>
            <td class="doc-no" style="width: 150pt">No. {{ $data['number'] }}</td>
        </tr></table>
    </div>
    <p class="muted">Recorded on the counter iPad and signed by the renter on the inspection record. Added after signing; it is not part of the agreement’s content hash.</p>
    @foreach ($handover as $h)
        @php $insp = $h['inspection']; @endphp
        <h2>{{ $h['title'] }} · {{ $insp->completed_at->tz($tz)->format('M j, Y g:i A T') }}</h2>
        <table class="grid"><tr>
            <td>{!! $cell('Odometer', $insp->odometer !== null ? number_format($insp->odometer).' mi' : null) !!}</td>
            <td>{!! $cell('Fuel', \App\Models\Inspection::fuelLabel($insp->fuel_eighths, true)) !!}</td>
            <td>{!! $cell('Staff', $insp->performer?->name) !!}</td>
            <td>{!! $cell('Renter signed', $h['renter']?->signer_name) !!}</td>
        </tr></table>
        <table class="thumbs" style="margin-top: 4pt">
            @foreach (array_chunk($h['photos'], 4) as $row)
                <tr>
                    @foreach ($row as $ph)
                        <td>@if ($ph['src'])<img src="{{ $ph['src'] }}" style="width: 118pt; height: 80pt" alt="">@else<div style="height: 80pt; border: .6pt dashed #c9d5e1"></div>@endif<br>{{ $ph['label'] }}</td>
                    @endforeach
                </tr>
            @endforeach
        </table>
        @if ($h['damages'] === [])
            <p class="muted" style="margin-top: 3pt">No damage marked.</p>
        @else
            <table class="grid" style="margin-top: 4pt">
                @foreach ($h['damages'] as $dm)
                    <tr>
                        <td style="width: 64pt">@if ($dm['src'])<img src="{{ $dm['src'] }}" style="width: 58pt; height: 40pt" alt="">@endif</td>
                        <td @class(['flag' => $dm['damage']->is_new])>{{ $dm['damage']->is_new ? 'NEW · ' : '' }}{{ $dm['damage']->summary() }}@if ($dm['damage']->charge_cents) · {{ \App\Support\Money::format($dm['damage']->charge_cents) }}@endif</td>
                    </tr>
                @endforeach
            </table>
        @endif
    @endforeach
@endif
</body>
</html>
