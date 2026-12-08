@php
    /** Figma "Documents & PDFs" 01 — Rental agreement (4 pages) + vehicle handover page. */
    /** @var \App\Models\Agreement $agreement */
    /** @var array<string, mixed> $data */
    /** @var array<string, mixed> $terms */
    $b = $data['business'];
    $r = $data['renter'];
    $c = $data['contact'];
    // Section 2 prints only when the renter gave a local contact, employer or referral (it is optional).
    $hasContact = collect($c)->filter(fn ($v) => filled($v))->isNotEmpty();
    $no = 0; // page 1 cards are numbered in order, without a gap when section 2 is left out
    $ins = $data['insurance'];
    $v = $data['vehicle'];
    $t = $data['trip'];
    $m = $data['mileage'];
    $ch = $data['charges'];
    $card = $data['card'];
    $signed = $agreement->isSigned();
    $fmt = fn ($at) => $at ? $at->tz($tz)->format('M j, Y g:i A T') : null;
    $val = fn ($x, string $empty = '—') => ($x === null || $x === '') ? $empty : $x;
    $copyLabel = $signed ? 'SIGNED · RENTER COPY' : 'NOT SIGNED YET';
    $renterName = trim(($r['first_name'] ?? '').' '.($r['last_name'] ?? ''));
    // Drawn, not typed: the bundled fonts have no check-mark glyph.
    $tick = '<img class="tick" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxOCIgaGVpZ2h0PSIxOCIgdmlld0JveD0iMCAwIDE4IDE4Ij48Y2lyY2xlIGN4PSI5IiBjeT0iOSIgcj0iOSIgZmlsbD0iIzFlOGU1YSIvPjxwYXRoIGQ9Ik01IDkuNGwyLjYgMi42TDEzIDYuNiIgZmlsbD0ibm9uZSIgc3Ryb2tlPSIjZmZmIiBzdHJva2Utd2lkdGg9IjIiIHN0cm9rZS1saW5lY2FwPSJyb3VuZCIgc3Ryb2tlLWxpbmVqb2luPSJyb3VuZCIvPjwvc3ZnPg==" alt="">';
    // ⅛ and friends aren't in the bundled fonts either; print them as plain fractions.
    $plainFractions = fn ($v) => is_array($v)
        ? array_merge($v, ['value' => strtr((string) ($v['value'] ?? ''), ['⅛' => '1/8', '⅜' => '3/8', '⅝' => '5/8', '⅞' => '7/8'])])
        : strtr((string) $v, ['⅛' => '1/8', '⅜' => '3/8', '⅝' => '5/8', '⅞' => '7/8']);
    $ch['fuel_per'] = $plainFractions($ch['fuel_per']);
    $allTerms = $terms['terms'];
    // Figma: page 2 = terms 1–4 (1–2 left, 3–4 right), page 3 = terms 5–10 (5–6 left, 7–10 right).
    // Rows of [left, right] so each row stays short enough for the page to break between them.
    $pages = [
        ['label' => 'Terms 1–4 of '.count($allTerms), 'rows' => [[[1, 2], [3, 4]]]],
        ['label' => 'Terms 5–'.count($allTerms).' of '.count($allTerms), 'rows' => [[[5, 6], range(7, max(7, count($allTerms)))]]],
    ];
    $byNumber = collect($allTerms)->keyBy('number');
    $fuelSteps = ['E', '¼', '½', '¾', 'F'];
    $fuelOut = $data['fuel']['out'] ?? null;
    $pickupInsp = collect($handover)->first(fn ($h) => ! $h['inspection']->isReturn());
    $returnInsp = collect($handover)->first(fn ($h) => $h['inspection']->isReturn());
    $header = fn (string $title, string $meta) => view('pdf.partials.doc-header', ['business' => $b, 'title' => $title, 'meta' => $meta])->render();
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Rental agreement {{ $data['number'] }}</title>
    @include('pdf.partials.doc-styles')
</head>
<body>
<img class="accent" src="{{ $accentBar }}" alt="">
@unless ($signed)<div class="draft">NOT SIGNED</div>@endunless

{{-- Doc / Footer: business line + copy, page x of y is drawn by AgreementPdf --}}
<div class="footer">
    {{ $b['name'] }} · operated by {{ $b['legal_name'] }} · {{ $signed ? 'Renter copy' : 'Draft: details can still change' }}
    @if ($signed) · Signed {{ $fmt($agreement->signed_at) }} · SHA-256 {{ \Illuminate\Support\Str::limit((string) $agreement->content_hash, 16, '…') }}@endif
</div>

{{-- ══ Page 1 — Details & charges ══════════════════════════════════ --}}
{!! $header('RENTAL AGREEMENT', 'No. '.$data['number'].' · Reservation #'.$data['reservation_number'].' · '.$t['out']) !!}

<table class="facts"><tr>
    @php $ageField = $data['min_age']; $ageApproved = ! is_array($ageField) || \App\Domain\Settings\SettingStatus::from($ageField['status'])->isApproved(); @endphp
    <td style="width: 150pt">
        {{-- Unapproved: the tag sits under the chip instead of inside it. --}}
        <span class="age">No driver under{{ $ageApproved ? ' '.(is_array($ageField) ? $ageField['value'] : $ageField) : '' }}</span>
        @unless ($ageApproved)<div style="margin-top: 3pt"><x-agreement.value :v="$ageField" pdf /></div>@endunless
    </td>
    <td style="width: 112pt"><div class="k">Date and time out</div><div class="v">{{ $t['out'] }}</div>@if (! empty($t['pickup_place']))<div class="p">{{ $t['pickup_place'] }}</div>@endif</td>
    <td style="width: 150pt"><div class="k">Date due (contract expires)</div><div class="v">{{ $t['due'] }}</div>@if (! empty($t['return_place']))<div class="p">{{ $t['return_place'] }}</div>@endif</td>
    <td class="right" style="vertical-align: middle"><span class="chip chip-teal">{{ $copyLabel }}</span></td>
</tr></table>

<table class="cols"><tr>
<td style="width: 300pt; padding-right: 10pt">
{{-- 1 Renter --}}
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="hd-no"><div class="no">{{ ++$no }}</div></td> <td class="card-title">Renter</td><td class="hd-chip">@if ($r['verified'])<span class="chip chip-green">ID CHECKED BY STAFF</span>@else<span class="chip chip-amber">ID NOT CHECKED YET</span>@endif</td></tr></table></div>
        <div class="card-body"><table class="fields">
            <colgroup><col style="width: 25%"><col style="width: 25%"><col style="width: 25%"><col style="width: 25%"></colgroup>
            <tr><td><div class="f-l">First name</div><div class="f-v">{{ $val($r['first_name'] ?? null) }}</div></td>
                <td><div class="f-l">Last name</div><div class="f-v">{{ $val($r['last_name'] ?? null) }}</div></td>
                <td colspan="2"><div class="f-l">Home phone</div><div class="f-v">{{ $val($r['phone']) }}</div></td></tr>
            <tr><td colspan="2"><div class="f-l">Home address</div><div class="f-v">{{ $val($r['address']) }}</div></td>
                <td colspan="2"><div class="f-l">City, state, ZIP</div><div class="f-v">{{ $val(trim(($r['city'] ?? '').', '.($r['state'] ?? '').' '.($r['zip'] ?? ''), ', ')) }}</div></td></tr>
            <tr><td colspan="2"><div class="f-l">Driver’s license #</div><div class="f-v mono">{{ $val($r['license'] ?? null) }}</div></td>
                <td><div class="f-l">License state</div><div class="f-v">{{ $val($r['license_state']) }}</div></td>
                <td><div class="f-l">Expires</div><div class="f-v">{{ $val($r['license_expires']) }}</div></td></tr>
            <tr><td colspan="2"><div class="f-l">Date of birth</div><div class="f-v">{{ $val(trim(($r['dob'] ?? '').(! empty($r['age_note']) ? ' · '.$r['age_note'] : ''), ' ·')) }}</div></td>
                <td colspan="2"><div class="f-l">License check</div>
                    @if ($r['verified'])<span class="verified">{!! $tick !!} Verified in person{{ ! empty($r['verified_by']) ? ' by '.$r['verified_by'] : '' }}</span>@else<div class="f-v soft">At the counter</div>@endif</td></tr>
        </table></div>
    </div>
{{-- One two-column block, so page 1 uses the space under the short Vehicle card and stays one sheet. --}}
{{-- 2 Local contact, employer & referral --}}
@if ($hasContact)
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="hd-no"><div class="no">{{ ++$no }}</div></td> <td class="card-title">Local contact, employer &amp; referral</td></tr></table></div>
        <div class="card-body"><table class="fields">
            <tr><td style="width: 50%"><div class="f-l">Local contact</div><div @class(['f-v', 'soft' => ! $c['local_contact']])>{{ $c['local_contact'] ? trim($c['local_contact'].($c['local_contact_phone'] ? ' · '.$c['local_contact_phone'] : '')) : 'Not provided (optional)' }}</div></td>
                <td><div class="f-l">Referred by</div><div @class(['f-v', 'soft' => ! $c['referred_by']])>{{ $val($c['referred_by']) }}</div></td></tr>
            <tr><td><div class="f-l">Employer · position</div><div @class(['f-v', 'soft' => ! $c['employer']])>{{ $c['employer'] ? trim($c['employer'].($c['position'] ? ' · '.$c['position'] : '')) : 'Not provided (optional)' }}</div></td>
                <td><div class="f-l">Employer address · phone</div><div @class(['f-v', 'soft' => ! $c['employer_address'] && ! $c['employer_phone']])>{{ $val(trim(($c['employer_address'] ?? '').($c['employer_phone'] ? ' · '.$c['employer_phone'] : ''), ' ·')) }}</div></td></tr>
        </table></div>
    </div>
@endif
{{-- 3 Renter's own insurance --}}
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="hd-no"><div class="no">{{ ++$no }}</div></td> <td class="card-title">Renter’s own insurance</td><td class="hd-chip">@if ($ins['company'] && $ins['policy'])<span class="chip chip-green">ON FILE</span>@else<span class="chip chip-red">REQUIRED</span>@endif</td></tr></table></div>
        <div class="card-body"><table class="fields">
            <tr><td style="width: 40%"><div class="f-l">Insurance provider</div><div class="f-v">{{ $val($ins['company']) }}</div></td>
                <td style="width: 34%"><div class="f-l">Policy #</div><div class="f-v mono">{{ $val($ins['policy']) }}</div></td>
                <td><div class="f-l">Expires</div><div class="f-v">{{ $val($ins['expires'] ?? null) }}</div></td></tr>
        </table></div>
    </div>
{{-- 4 Additional drivers --}}
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="hd-no"><div class="no">{{ ++$no }}</div></td> <td class="card-title">Additional drivers</td></tr></table></div>
        <div class="card-body">
            <p class="muted" style="font-size: 6pt; line-height: 8.4pt; margin-bottom: 6pt">Only the persons named below are authorized as additional drivers. If none, “NONE” is printed and initialed by the renter.</p>
            @if ($data['drivers'] === [])
                <div class="f-v b">NONE — only the renter may drive.</div>
            @else
                <table class="fields">
                    <colgroup><col style="width: 32%"><col style="width: 22%"><col style="width: 26%"><col style="width: 20%"></colgroup>
                    @foreach ($data['drivers'] as $d)
                        <tr><td style="width: 32%"><div class="f-l">Name</div><div class="f-v">{{ $d['name'] }}</div></td>
                            <td><div class="f-l">Date of birth</div><div class="f-v">{{ $val($d['dob'] ?? null) }}</div></td>
                            <td><div class="f-l">License #</div><div class="f-v mono">{{ $val($d['license']) }}</div></td>
                            <td><div class="f-l">Expires</div><div class="f-v">{{ $val($d['expires']) }}</div></td></tr>
                        @if ($d['verified'])<tr><td colspan="4"><span class="verified">{!! $tick !!} License verified in person</span></td></tr>@endif
                    @endforeach
                </table>
            @endif
            <p class="muted" style="margin-top: 5pt; font-size: 6.2pt">Fee for each extra driver: <x-agreement.value :v="$data['additional_driver_fee']" pdf /></p>
        </div>
    </div>
    <div class="note note-amber" style="margin-bottom: 7pt"><div class="t">* Estimate · longest allowed <x-agreement.value :v="$t['max_days']" pdf /> days</div><div class="x">{{ $terms['estimate_note'] }}</div></div>
    <div class="note note-teal"><div class="x">@if (str_starts_with($terms['florida_note'], 'Florida Note: '))<b>Florida Note:</b> {{ \Illuminate\Support\Str::after($terms['florida_note'], 'Florida Note: ') }}@else{{ $terms['florida_note'] }}@endif</div></div>
</td>
<td>
{{-- 5 Vehicle --}}
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="hd-no"><div class="no">{{ ++$no }}</div></td> <td class="card-title">Vehicle</td></tr></table></div>
        <div class="card-body"><table class="fields">
            {{-- Two rows of three keep page 1 on one sheet. --}}
            <colgroup><col style="width: 30%"><col style="width: 28%"><col style="width: 42%"></colgroup>
            <tr><td><div class="f-l">Vehicle #</div><div class="f-v mono">{{ $v['unit'] ?? 'At pickup' }}</div></td>
                <td><div class="f-l">Year / make</div><div class="f-v">{{ $val($v['year_make'] ?? null) }}</div></td>
                <td><div class="f-l">Model / color</div><div class="f-v">{{ $val(isset($v['model_color']) ? str_replace(' / ', ' · ', $v['model_color']) : null) }}</div></td></tr>
            <tr><td><div class="f-l">License plate</div><div class="f-v mono">{{ $val($v['plate'] ?? null) }}</div></td>
                <td><div class="f-l">Max payload</div><div @class(['f-v', 'soft' => empty($v['max_payload'])])>{{ $val($v['max_payload'] ?? null) }}</div></td>
                <td><div class="f-l">VIN</div><div class="f-v mono">{{ $val($v['vin'] ?? null) }}</div></td></tr>
        </table></div>
    </div>
{{-- 6 Trip, miles & fuel --}}
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="hd-no"><div class="no">{{ ++$no }}</div></td> <td class="card-title">Trip, miles &amp; fuel</td></tr></table></div>
        <div class="card-body"><table class="fields">
            {{-- Three rows of three keep page 1 on one sheet. --}}
            <colgroup><col style="width: 33%"><col style="width: 33%"><col style="width: 34%"></colgroup>
            <tr><td><div class="f-l">Odometer out</div>@if ($m['odometer_out'])<div class="f-v mono">{{ $m['odometer_out'] }}</div>@else<div class="f-v soft">At pickup</div>@endif</td>
                <td><div class="f-l">Odometer in</div>@if ($m['odometer_in'])<div class="f-v mono">{{ $m['odometer_in'] }}</div>@else<div class="f-v soft">At return</div>@endif</td>
                <td><div class="f-l">Miles driven</div><div class="f-v soft">{{ $m['driven'] ?? 'At return' }}</div></td></tr>
            <tr><td><div class="f-l">Miles allowed</div><div class="f-v"><x-agreement.value :v="$m['allowed']" pdf /></div></td>
                <td><div class="f-l">Chargeable miles</div><div class="f-v soft">At return</div></td>
                <td><div class="f-l">Per extra mile</div><div class="f-v"><x-agreement.value :v="$m['overage_per_mile']" pdf /></div></td></tr>
            <tr><td colspan="2"><div class="f-l">Fuel out (E ¼ ½ ¾ F)</div>
                    <table class="fuel" style="width: 110pt; margin-top: 2pt"><tr>
                        @foreach ($fuelSteps as $i => $step)
                            @if ($i > 0)<td class="gap"></td>@endif
                            <td @class(['on' => $fuelOut === $step])>{{ $step }}</td>
                        @endforeach
                    </tr></table>
                    @if ($fuelOut && ! in_array($fuelOut, $fuelSteps, true))<div class="f-v" style="margin-top: 2pt">{{ $fuelOut }}</div>@endif</td>
                <td><div class="f-l">Fuel in</div><div @class(['f-v', 'soft' => empty($data['fuel']['in'])])>{{ $data['fuel']['in'] ?? 'At return' }}</div></td></tr>
        </table></div>
    </div>
{{-- 7 Charges --}}
    <div class="card" style="margin-bottom: 0">
        <div class="card-head"><table class="hd"><tr><td class="hd-no"><div class="no">{{ ++$no }}</div></td> <td class="card-title">Charges</td></tr></table></div>
        <div class="rates-note">Rates do not include fuel</div>
        <table class="charges">
            <tr><td>{{ $ch['rental'] }} *</td><td class="amt">{{ $ch['rental_amount'] }}</td></tr>
            @foreach ($ch['lines'] as $line)
                <tr><td>{{ $line['label'] }}</td><td class="amt">{{ $line['amount'] }}</td></tr>
            @endforeach
            @php $approved = fn ($f) => ! is_array($f) || \App\Domain\Settings\SettingStatus::from($f['status'])->isApproved(); @endphp
            {{-- Each extra and extra driver is already a line above; the summary row only shows "None" or a price still awaiting approval. --}}
            @unless ($approved($ch['extras']) && (in_array($ch['extras']['value'] ?? $ch['extras'], ['None', null, ''], true) || ($ch['has_addon_lines'] ?? false)))
                <tr><td>Extras</td><td class="amt"><x-agreement.value :v="$ch['extras']" pdf /></td></tr>
            @endunless
            @if ($ch['additional_drivers'] !== 'N/A' && ! ($ch['has_driver_lines'] ?? false))<tr><td>Additional drivers</td><td class="amt">{{ $ch['additional_drivers'] }}</td></tr>@endif
            {{-- The surcharge is listed above as a line when it applies; the tag still shows while it's unapproved. --}}
            @unless ($approved($ch['surcharge']) && collect($ch['lines'])->contains(fn ($l) => str_contains(strtolower($l['label']), 'surcharge')))
                <tr><td>Government daily surcharge</td><td class="amt"><x-agreement.value :v="$ch['surcharge']" pdf empty="None" /></td></tr>
            @endunless
            <tr class="sub"><td>Subtotal · mileage &amp; rental charges</td><td class="amt">{{ $ch['subtotal'] }}</td></tr>
            <tr><td>Mileage overage</td><td class="amt">{{ $ch['mileage_overage'] }}</td></tr>
            <tr><td>Fuel charge if not returned as given</td><td class="amt"><x-agreement.value :v="$ch['fuel_per']" pdf /></td></tr>
            <tr><td>Sales tax</td><td class="amt"><x-agreement.value :v="$ch['tax']" pdf /></td></tr>
            <tr><td>Less credits · Other charges (tolls, tickets)</td><td class="amt">{{ $ch['credits'] }} · {{ $ch['other'] }}</td></tr>
            <tr class="sub"><td>Total charges</td><td class="amt">{{ $ch['total'] }}</td></tr>
            <tr class="paid"><td>Paid{{ $card ? ' · '.$card['brand'].' '.$card['last4'].' via Stripe' : '' }}</td><td class="amt">−{{ $ch['paid'] }}</td></tr>
            <tr><td>Less deposit (card hold)</td><td class="amt"><x-agreement.value :v="$ch['deposit']" pdf /> hold</td></tr>
            <tr class="due"><td>Balance due</td><td class="amt">{{ $ch['balance'] }}</td></tr>
            <tr class="last"><td>Cash refund · renter initials</td><td class="amt">{{ $ch['cash_refund'] }}</td></tr>
        </table>
    </div>
</td>
</tr></table>



{{-- ══ Pages 2 and 3 — Terms and conditions ════════════════════════ --}}
@foreach ($pages as $p => $page)
    <div class="page-break"></div>
    {!! $header('TERMS AND CONDITIONS', 'Agreement No. '.$data['number'].' · '.$page['label']) !!}
    @if ($p === 0)
        <div class="intro">Rentor hereby rents to the Rentee identified on page 1 the vehicle described, subject to all the terms and provisions of this Agreement. “Rentor” means {{ rtrim((string) $b['legal_name'], '.') }}. “Rentee” means the renter named on page 1.
            @if (! $agreement->template->isApproved()) <span class="tag">Needs client approval</span>@endif</div>
    @endif
    @foreach ($page['rows'] as $row)
    <table class="cols"><tr>
        @foreach ($row as $side => $numbers)
            <td style="width: 50%; {{ $side === 0 ? 'padding-right: 9pt' : 'padding-left: 9pt' }}">
                @foreach ($numbers as $n)
                    @php $term = $byNumber->get($n); @endphp
                    @continue($term === null)
                    @php $parts = \App\Domain\Agreements\AgreementPdf::termParts($term['body']); $mark = $initials->get('term_'.$term['number']); @endphp
                    <div class="term">
                        <table class="hd"><tr><td class="hd-no"><div class="term-no">{{ $term['number'] }}</div></td> <td class="term-title">{{ $term['title'] }}</td></tr></table>
                        @if ($parts['intro'] !== '')<div class="term-text">{{ $parts['intro'] }}</div>@endif
                        @if ($parts['items'] !== [])
                            <div class="term-items">
                                @foreach ($parts['items'] as [$marker, $text])
                                    <div class="item"><span class="m">{{ $marker }}</span>{{ $text }}</div>
                                @endforeach
                            </div>
                        @endif
                        @if ($parts['outro'] !== '')
                            @php [$caps, $rest] = preg_match('/^([A-Z][A-Z \'’.,]{12,}?\.)\s*(.*)$/su', $parts['outro'], $mm) ? [$mm[1], $mm[2]] : ['', $parts['outro']]; @endphp
                            @if ($caps)<div class="term-text term-strong">{{ $caps }}</div>@endif
                            @if ($rest)<div class="term-text">{{ $rest }}</div>@endif
                        @endif
                        @if ($term['pending'])<div style="margin-top: 4pt"><span class="tag">Policy pending: exact wording</span></div>@endif
                        <table class="read"><tr>
                            <td>Read and initialed by renter</td>
                            <td class="right mono" style="width: 50pt; font-size: 5.4pt">{{ $mark ? $mark->initialed_at->tz($tz)->format('g:i A') : '' }}</td>
                            <td class="right" style="width: 40pt"><span @class(['initials', 'empty' => ! $mark])>{{ $mark ? $initialsText : 'INITIAL' }}</span></td>
                        </tr></table>
                    </div>
                @endforeach
            </td>
        @endforeach
    </tr></table>
    @endforeach
@endforeach

{{-- ══ Page 4 — Sign-off ═══════════════════════════════════════════ --}}
<div class="page-break"></div>
{!! $header('AGREEMENT SIGN-OFF', 'Agreement No. '.$data['number'].' · Reservation #'.$data['reservation_number']) !!}

<table class="cols"><tr>
<td style="width: 50%; padding-right: 5pt">
    <div class="warnbox">
        <div class="h">WARNING</div>
        <ul>
            <li>Read carefully all conditions on pages 2 and 3.</li>
            <li>Report all accidents immediately: {{ $b['phone'] }}.</li>
            <li>You are responsible for all traffic violations, tolls and parking tickets.</li>
            <li>Only minimum liability insurance on an excess basis is provided, as stated in term 5.</li>
        </ul>
    </div>
</td>
<td style="width: 50%; padding-left: 5pt">
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="card-title">Extensions</td></tr></table></div>
        <div class="card-body">
            <table class="mini">
                <tr><th>Extend to</th><th>Extra deposit</th><th>Date</th><th>Initials</th></tr>
                <tr><td>{{ $data['extension']['to'] ?? '—' }}</td><td>{{ $data['extension']['deposit'] ?? '—' }}</td><td>{{ $data['extension']['date'] ?? '—' }}</td><td>{{ $data['extension']['initials'] ?? '—' }}</td></tr>
            </table>
            <p class="muted" style="font-size: 5.6pt; margin-top: 5pt">Extensions are requested online or by phone and added here with a new card charge. The <x-agreement.value :v="$t['max_days']" pdf />-day limit still applies.</p>
        </div>
    </div>
</td>
</tr></table>
<table class="cols"><tr>
<td style="width: 50%; padding-right: 5pt">
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="card-title">Renter acknowledges</td></tr></table></div>
        <div class="card-body"><table class="acks">
            @foreach ($terms['acknowledgements'] as $ack)
                @php $mark = $initials->get($ack['key']); @endphp
                <tr>
                    <td style="width: 15pt">@if ($mark)<img class="check-img" src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIHdpZHRoPSIxOCIgaGVpZ2h0PSIxOCIgdmlld0JveD0iMCAwIDE4IDE4Ij48cmVjdCB3aWR0aD0iMTgiIGhlaWdodD0iMTgiIHJ4PSI0IiBmaWxsPSIjMDA4ZmE1Ii8+PHBhdGggZD0iTTQuOCA5LjRsMi44IDIuOEwxMy4yIDYuNCIgZmlsbD0ibm9uZSIgc3Ryb2tlPSIjZmZmIiBzdHJva2Utd2lkdGg9IjIuMiIgc3Ryb2tlLWxpbmVjYXA9InJvdW5kIiBzdHJva2UtbGluZWpvaW49InJvdW5kIi8+PC9zdmc+" alt="Initialed">@else<span class="check off"></span>@endif</td>
                    <td>{{ $ack['text'] }}</td>
                    <td class="right muted mono" style="width: 44pt; font-size: 5.4pt">{{ $mark ? $initialsText.' · '.$mark->initialed_at->tz($tz)->format('g:i A') : '' }}</td>
                </tr>
            @endforeach
        </table></div>
    </div>
</td>
<td style="width: 50%; padding-left: 5pt">
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="card-title">Check-out and check-in</td></tr></table></div>
        <div class="card-body"><table class="fields">
            <tr><td style="width: 55%"><div class="f-l">Checked out by</div>
                    @if ($pickupInsp)<div class="f-v">{{ $pickupInsp['inspection']->performer?->name ?? '—' }} · {{ $pickupInsp['inspection']->completed_at->tz($tz)->format('D, M j, Y g:i A') }}</div>
                    @else<div class="f-v{{ ($data['signoff']['checked_out_by'] ?? null) ? '' : ' soft' }}">{{ $data['signoff']['checked_out_by'] ?? 'At pickup' }}</div>@endif</td>
                <td><div class="f-l">Checked in by</div>
                    @if ($returnInsp)<div class="f-v">{{ $returnInsp['inspection']->performer?->name ?? '—' }} · {{ $returnInsp['inspection']->completed_at->tz($tz)->format('M j, g:i A') }}</div>
                    @else<div class="f-v soft">At return</div>@endif</td></tr>
            <tr><td><div class="f-l">Pickup inspection</div>
                    @if ($pickupInsp)<div class="f-v mono">{{ $data['reservation_number'] }}-OUT · {{ collect($pickupInsp['photos'])->whereNotNull('src')->count() }} photos</div>@else<div class="f-v soft">At pickup</div>@endif</td>
                <td><div class="f-l">Return inspection</div>
                    @if ($returnInsp)<div class="f-v mono">{{ $data['reservation_number'] }}-IN · {{ collect($returnInsp['photos'])->whereNotNull('src')->count() }} photos</div>@else<div class="f-v soft">{{ $data['reservation_number'] }}-IN · at return</div>@endif</td></tr>
        </table></div>
    </div>
</td>
</tr></table>
<table class="cols"><tr>
<td style="width: 50%; padding-right: 5pt">
    <div class="card">
        <div class="card-head"><table class="hd"><tr><td class="card-title">Payment card on file</td></tr></table></div>
        <div class="card-body">
            <table class="fields">
                <tr><td style="width: 34%"><div class="f-l">Card company</div><div class="f-v">{{ $card['brand'] ?? '—' }}</div></td>
                    <td style="width: 33%"><div class="f-l">Card number</div><div class="f-v mono">{{ $card['last4'] ?? '—' }}</div></td>
                    <td><div class="f-l">Expires</div><div class="f-v">{{ $card['expires'] ?? '—' }}</div></td></tr>
                <tr><td colspan="2"><div class="f-l">Verified</div>@if ($card)<div class="f-v" style="color: #1e8e5a; font-weight: 600">Yes · Stripe card check passed</div>@else<div class="f-v soft">No card on file yet</div>@endif</td>
                    <td><div class="f-l">Security deposit</div><div class="f-v"><x-agreement.value :v="$ch['deposit']" pdf /> card hold</div></td></tr>
            </table>
            <p class="muted" style="font-size: 5.6pt; margin-top: 5pt">Full card numbers are never printed or stored by {{ $b['name'] }}.</p>
        </div>
    </div>
</td>
<td style="width: 50%; padding-left: 5pt">
    <div class="lawbox">
        <div class="h">ATTENTION LAW ENFORCEMENT:</div> <div class="x">{{ preg_replace('/^attention law enforcement:\s*/i', '', $terms['law_enforcement_notice']) }} {{ $b['legal_name'] }}: {{ $b['phone'] }}.</div>
    </div>

    <div class="auth">
        <div class="h">CARD AUTHORIZATION</div>
        <div class="x">Rentee expressly authorizes Rentor to process a credit card charge, if any, in Rentee’s name for charges made hereunder. Cards are processed by Stripe; {{ $b['name'] }} never stores the full card number.</div>
    </div>
</td>
</tr></table>

<div class="before">
    <div class="h">BEFORE YOU RETURN THE CAR</div>
    <table><tr>
        <td><div class="f-l">When &amp; where</div><div class="f-v" style="font-size: 6.6pt; line-height: 9pt">{{ $t['due'] }}{{ ! empty($t['return_place']) ? ' at '.$t['return_place'] : '' }}.</div></td>
        <td><div class="f-l">Fuel</div><div class="f-v" style="font-size: 6.6pt; line-height: 9pt">Bring it back with the fuel it went out with to avoid a refuel charge of <x-agreement.value :v="$ch['fuel_per']" pdf />.</div></td>
        <td><div class="f-l">Belongings &amp; sand</div><div class="f-v" style="font-size: 6.6pt; line-height: 9pt">Check seats, trunk and glove box. Heavy sand or pet hair may add a cleaning fee.</div></td>
        <td><div class="f-l">Questions</div><div class="f-v" style="font-size: 6.6pt; line-height: 9pt">Call or text {{ $b['phone'] }} before you drop it off.</div></td>
    </tr></table>
</div>

<div class="sigs">
    <table><tr>
        <td style="width: 50%; padding-right: 14pt">
            <div class="sig-line"><table><tr><td class="sig-x" style="width: 10pt; vertical-align: bottom">x</td><td style="vertical-align: bottom">
                @if ($renterSignatureImage)<img src="{{ $renterSignatureImage }}" alt="Renter signature">@elseif ($signed)<span class="sig-name">{{ $renterSignature?->signer_name }}</span>@endif
            </td></tr></table></div>
            <div class="sig-l">Renter signature <span class="muted" style="font-weight: 400; text-transform: none; letter-spacing: 0">{{ $renterSignature ? $renterSignature->signer_name.' · '.$fmt($renterSignature->signed_at) : $renterName }}</span></div>
        </td>
        <td style="width: 50%; padding-left: 14pt">
            <div class="sig-line"><table><tr><td class="sig-x" style="width: 10pt; vertical-align: bottom">x</td><td style="vertical-align: bottom">
                @if ($clerkSignature)<span class="sig-name">{{ $clerkSignature->signer_name }}</span>@endif
            </td></tr></table></div>
            <div class="sig-l">Rental clerk signature <span class="muted" style="font-weight: 400; text-transform: none; letter-spacing: 0">{{ $clerkSignature ? $clerkSignature->signer_name.' · '.$fmt($clerkSignature->signed_at) : 'Added at pickup' }}</span></div>
        </td>
    </tr></table>
</div>

<div class="esig"><table><tr>
    <td class="k">E-SIGNATURE RECORD</td>
    <td class="x">
        @if ($renterSignature)
            Signed {{ $renterSignature->device_label ? 'on the '.lcfirst($renterSignature->device_label) : $renterSignature->channel->label() }} · {{ $fmt($renterSignature->signed_at) }} · IP {{ $renterSignature->ip }} · Agreement version {{ $agreement->template->version }} · Document {{ $data['number'] }}-v{{ $agreement->version }}<br>
            SHA-256 {{ $agreement->content_hash }}<br>
            “{{ $renterSignature->consent_text }}”
        @else
            Not signed yet.
        @endif
    </td>
</tr></table></div>

{{-- ══ Vehicle handover (added after pickup and after return) ══════════ --}}
@if ($handover !== [])
    <div class="page-break"></div>
    {!! $header('Vehicle handover', 'Agreement No. '.$data['number'].' · '.trim(($v['year_make'] ?? '').' '.str_replace(' / ', ' · ', $v['model_color'] ?? '')).' · Plate '.($v['plate'] ?? '—')) !!}
    <div class="intro">Recorded on the counter iPad and signed by the renter on the inspection record. Added after signing; it is not part of the agreement’s content hash.</div>
    @foreach ($handover as $h)
        @php $insp = $h['inspection']; @endphp
        <div class="card">
            <div class="card-head"><table class="hd"><tr><td class="card-title">{{ $h['title'] }} · {{ $insp->completed_at->tz($tz)->format('D, M j, Y g:i A T') }}</td><td class="hd-chip"><span class="chip {{ $insp->isReturn() ? 'chip-teal' : 'chip-green' }}">{{ $data['reservation_number'] }}-{{ $insp->isReturn() ? 'IN' : 'OUT' }}</span></td></tr></table></div>
            <div class="card-body">
                <table class="fields" style="margin-bottom: 8pt"><tr>
                    <td style="width: 25%"><div class="f-l">Odometer</div><div class="f-v mono">{{ $insp->odometer !== null ? number_format($insp->odometer).' mi' : '—' }}</div></td>
                    <td style="width: 25%"><div class="f-l">Fuel</div><div class="f-v">{{ \App\Models\Inspection::fuelLabel($insp->fuel_eighths, true) }}</div></td>
                    <td style="width: 25%"><div class="f-l">Staff</div><div class="f-v">{{ $insp->performer?->name ?? '—' }}</div></td>
                    <td><div class="f-l">Renter signed</div><div class="f-v">{{ $h['renter']?->signer_name ?? '—' }}</div></td>
                </tr></table>
                <table class="thumbs">
                    @foreach (array_chunk($h['photos'], 4) as $row)
                        <tr>
                            @foreach ($row as $ph)
                                <td>@if ($ph['src'])<img src="{{ $ph['src'] }}" alt="">@else<div class="none"></div>@endif<div style="margin-top: 2pt">{{ $ph['label'] }}</div></td>
                            @endforeach
                        </tr>
                    @endforeach
                </table>
                @if ($h['damages'] === [])
                    <p class="verified" style="margin-top: 2pt">{!! $tick !!} No damage marked.</p>
                @else
                    <table class="mini" style="margin-top: 2pt">
                        @foreach ($h['damages'] as $dm)
                            <tr>
                                <td style="width: 66pt">@if ($dm['src'])<img src="{{ $dm['src'] }}" style="width: 58pt; height: 40pt" alt="">@endif</td>
                                <td @class(['flag' => $dm['damage']->is_new])>{{ $dm['damage']->is_new ? 'NEW · ' : '' }}{{ $dm['damage']->summary() }}@if ($dm['damage']->charge_cents) · {{ \App\Support\Money::format($dm['damage']->charge_cents) }}@endif</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </div>
        </div>
    @endforeach
@endif
</body>
</html>
