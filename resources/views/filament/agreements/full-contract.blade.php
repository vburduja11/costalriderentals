@php
    use App\Enums\SignatureRole;
    use App\Filament\Resources\Agreements\Pages\AgreementPage;
    $a = $this->record;
    $d = $this->data();
    $t = $this->terms();
    $r = $d['renter'];
    $c = $d['contact'];
    $ins = $d['insurance'];
    $v = $d['vehicle'];
    $trip = $d['trip'];
    $m = $d['mileage'];
    $ch = $d['charges'];
    $card = $d['card'];
    $first = $r['first_name'] ?? 'the renter';
    $initials = $a->initials->keyBy('term_key');
    $initialsText = $a->signatures->first(fn ($s) => $s->kind === 'initials')?->signer_name;
    $renterSig = $a->signature(SignatureRole::Renter);
    $clerkSig = $a->signature(SignatureRole::Staff);
    $stage = $a->stage();
@endphp
<x-filament-panels::page>
    <div class="crr-rentor" data-test="rentor">
        <x-filament::icon icon="heroicon-o-document-text" class="crr-rentor__icon" />
        <div class="crr-rentor__text">
            <p class="crr-rentor__title">Rentor: {{ $d['business']['legal_name'] }} · {{ $d['business']['address'] }} · {{ $d['business']['phone'] }}</p>
            <p class="crr-rentor__sub">Agreement no. {{ $a->number }} · Comes from Settings › Business details</p>
        </div>
        <span class="crr-rentor__age">No driver under <x-agreement.value :v="$d['min_age']" /></span>
        <x-status-badge :tone="$stage['tone']" :icon="$stage['icon']">{{ $a->isSigned() ? $stage['label'] : 'Not signed yet' }}</x-status-badge>
    </div>

    <div class="crr-two-col crr-two-col--contract">
        <div class="crr-list">
            <section class="crr-card" id="renter">
                <header class="crr-card__head crr-card__head--split">
                    <div class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-users" /></span><h2 class="crr-card__title">Renter (Rentee)</h2></div>
                    @if ($r['verified'])<x-status-badge tone="success" icon="heroicon-o-check-circle">ID verified</x-status-badge>@else<x-status-badge tone="warning" icon="heroicon-o-clock">ID not approved yet</x-status-badge>@endif
                </header>
                <div class="crr-fields">
                    <x-agreement.field label="First name" :value="$r['first_name']" :verified="$r['verified']" />
                    <x-agreement.field label="Last name" :value="$r['last_name']" :verified="$r['verified']" />
                    <x-agreement.field label="Home phone" :value="$r['phone']" />
                    <x-agreement.field label="Home address" :value="$r['address']" wide />
                    <x-agreement.field label="City" :value="$r['city']" />
                    <x-agreement.field label="State" :value="$r['state']" />
                    <x-agreement.field label="ZIP code" :value="$r['zip']" />
                    <x-agreement.field label="Date of birth" :value="$r['dob'] ?? 'Hidden'" :verified="$r['verified']" locked />
                    <x-agreement.field label="Driver’s license #" :value="$r['license']" :verified="$r['verified']" locked />
                    <x-agreement.field label="License state" :value="$r['license_state']" :verified="$r['verified']" />
                    <x-agreement.field label="License expires" :value="$r['license_expires']" :verified="$r['verified']" />
                </div>
            </section>

            <section class="crr-card" id="contact">
                <header class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-phone" /></span><h2 class="crr-card__title">Local contact, employer, referral</h2></header>
                <div class="crr-fields">
                    <x-agreement.field empty="Optional" label="Local contact" :value="$c['local_contact']" />
                    <x-agreement.field empty="Optional" label="Contact phone" :value="$c['local_contact_phone']" />
                    <x-agreement.field empty="Optional" label="Employer" :value="$c['employer']" />
                    <x-agreement.field empty="Optional" label="Position" :value="$c['position']" />
                    <x-agreement.field empty="Optional" label="Employer phone" :value="$c['employer_phone']" />
                    <x-agreement.field empty="Optional" label="Employer address" :value="$c['employer_address']" wide />
                    <x-agreement.field empty="Optional" label="Referred by" :value="$c['referred_by']" />
                </div>
            </section>

            <section class="crr-card" id="insurance">
                <header class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-shield-check" /></span><h2 class="crr-card__title">Renter’s own insurance</h2></header>
                <div class="crr-fields crr-fields--2">
                    <x-agreement.field empty="Optional" label="Insurance company" :value="$ins['company']" />
                    <x-agreement.field empty="Optional" label="Policy #" :value="$ins['policy']" locked />
                    <x-agreement.field empty="Optional" label="Agent" :value="$ins['agent'] ?? 'Not given'" />
                    <x-agreement.field empty="Optional" label="Insurance phone" :value="$ins['phone']" />
                </div>
                <p class="crr-info-note"><x-filament::icon icon="heroicon-o-information-circle" />{{ $t['florida_note'] }} Printed on the agreement automatically.</p>
            </section>

            <section class="crr-card" id="drivers">
                <header class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-user-plus" /></span><h2 class="crr-card__title">Additional drivers</h2></header>
                @if ($d['drivers'] === [])
                    <p class="crr-none-row"><x-filament::icon icon="heroicon-o-check-circle" />NONE: only {{ $first }} may drive (paper: "if none, print NONE")</p>
                @endif
                @foreach ($d['drivers'] as $x)
                    <div class="crr-fields crr-fields--4">
                        <x-agreement.field label="Name" :value="$x['name']" :verified="$x['verified']" />
                        <x-agreement.field label="Date of birth" :value="$x['dob']" locked />
                        <x-agreement.field label="License #" :value="$x['license']" locked />
                        <x-agreement.field label="Expires" :value="$x['expires']" />
                    </div>
                @endforeach
                <div class="crr-card__row"><span class="crr-card__note">Fee and limit for extra drivers</span><x-agreement.value :v="$d['additional_driver_fee']" /></div>
            </section>

            <section class="crr-card" id="trip">
                <header class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-truck" /></span><h2 class="crr-card__title">Vehicle</h2></header>
                <div class="crr-fields">
                    <x-agreement.field label="Vehicle # (unit)" :value="$v['unit'] ?? 'Assigned at pickup'" />
                    <x-agreement.field label="VIN" :value="AgreementPage::maskVin($v['vin'] ?? null) ?? '—'" />
                    <x-agreement.field label="License plate" :value="$v['plate'] ?? '—'" />
                    <x-agreement.field label="Year / make" :value="$v['year_make'] ?? '—'" />
                    <x-agreement.field label="Model / color" :value="$v['model_color'] ?? '—'" />
                    <x-agreement.field label="Max payload" :value="$v['max_payload'] ?? 'From vehicle record'" />
                </div>
            </section>

            <section class="crr-card">
                <header class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-map" /></span><h2 class="crr-card__title">Trip, mileage and fuel</h2></header>
                <div class="crr-fields">
                    <x-agreement.field label="Date and time out" :value="$trip['out']" />
                    <x-agreement.field label="Due back" :value="$trip['due']" />
                    <x-agreement.field label="Rental length">{{ $trip['days'] }} {{ str('day')->plural($trip['days']) }} · max <x-agreement.value :v="$trip['max_days']" /></x-agreement.field>
                    <x-agreement.field label="Odometer out" :value="$m['odometer_out'] ?? 'At pickup'" :muted="$m['odometer_out'] === null" />
                    <x-agreement.field label="Odometer in" value="At return" muted />
                    <x-agreement.field label="Miles driven" value="Auto: in − out" muted />
                    <x-agreement.field label="Miles allowed"><x-agreement.value :v="$m['allowed']" /></x-agreement.field>
                    <x-agreement.field label="Chargeable miles" value="Auto: driven − allowed" muted />
                    <x-agreement.field label="Price per extra mile"><x-agreement.value :v="$m['overage_per_mile']" /></x-agreement.field>
                </div>
                <div class="crr-fuel">
                    <span class="crr-field__label">Fuel out</span>
                    @foreach (['E', '¼', '½', '¾', 'F'] as $level)
                        <span @class(['crr-fuel__pill', 'is-on' => ($d['fuel']['out'] ?? null) === $level])>{{ $level }}</span>
                    @endforeach
                    <span class="crr-card__note crr-fuel__in">Fuel in: {{ $d['fuel']['in'] ?? 'at return' }}</span>
                </div>
                <p class="crr-warn-note"><x-filament::icon icon="heroicon-o-exclamation-triangle" />{{ $t['estimate_note'] }} A rental can never go past the longest rental length.</p>
            </section>
        </div>

        <div class="crr-list">
            <section class="crr-card" id="money">
                <header class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-currency-dollar" /></span><h2 class="crr-card__title">Charges</h2></header>
                <p class="crr-card__note">Rates do not include fuel</p>
                <dl class="crr-charges">
                    <dt>{{ $ch['rental'] }}</dt><dd>{{ $ch['rental_amount'] }}</dd>
                    <dt>Additional drivers</dt><dd>{{ $ch['additional_drivers'] }}</dd>
                    <dt>Government daily surcharge</dt><dd><x-agreement.value :v="$ch['surcharge']" empty="None" /></dd>
                    <dt>Extras</dt><dd><x-agreement.value :v="$ch['extras']" /></dd>
                    <dt class="crr-charges__strong">Total mileage &amp; rental</dt><dd class="crr-charges__strong">{{ $ch['rental_amount'] }}</dd>
                    <dt>Mileage overage</dt><dd>{{ $ch['mileage_overage'] }}</dd>
                    <dt>Fuel charge</dt><dd><x-agreement.value :v="$ch['fuel_per']" /></dd>
                    <dt>Subtotal</dt><dd>{{ $ch['subtotal'] }}</dd>
                    <dt>Sales tax</dt><dd><x-agreement.value :v="$ch['tax']" /></dd>
                    <dt>Less credits</dt><dd>{{ $ch['credits'] }}</dd>
                    <dt>Other (tolls, tickets, cleaning)</dt><dd>{{ $ch['other'] }}</dd>
                    <dt class="crr-charges__strong">Total charges</dt><dd class="crr-charges__strong">{{ $ch['total'] }}</dd>
                    <dt>Less deposit</dt><dd><x-agreement.value :v="$ch['deposit']" /></dd>
                    <dt>Paid online</dt><dd class="crr-charges__paid">− {{ $ch['paid'] }}</dd>
                </dl>
                <div class="crr-balance"><span>Balance due</span><strong>{{ $ch['balance'] }}</strong></div>
                <div class="crr-card__row"><span class="crr-card__note">Cash refund · renter initials</span><span>{{ $ch['cash_refund'] }}</span></div>
            </section>

            <section class="crr-card">
                <header class="crr-card__head crr-card__head--split">
                    <div class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-credit-card" /></span><h2 class="crr-card__title">Payment card</h2></div>
                    @if ($card)<x-status-badge tone="success" icon="heroicon-o-check-circle">Verified</x-status-badge>@endif
                </header>
                @if ($card)
                    <div class="crr-fields">
                        <x-agreement.field label="Card" :value="$card['brand']" verified />
                        <x-agreement.field label="Number" :value="$card['last4']" locked />
                        <x-agreement.field label="Expires" :value="$card['expires']" />
                    </div>
                @else
                    <p class="crr-empty">No card payment yet.</p>
                @endif
            </section>

            <section class="crr-card">
                <header class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-calendar" /></span><h2 class="crr-card__title">Extension</h2></header>
                <div class="crr-fields crr-fields--2">
                    <x-agreement.field label="Extend to" :value="$d['extension']['to'] ?? '—'" muted />
                    <x-agreement.field label="Extra deposit" :value="$d['extension']['deposit'] ?? '—'" muted />
                    <x-agreement.field label="Date" :value="$d['extension']['date'] ?? '—'" muted />
                    <x-agreement.field label="Renter initials" :value="$d['extension']['initials'] ?? '—'" muted />
                </div>
            </section>

            <section class="crr-card" id="signatures">
                <header class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-pencil-square" /></span><h2 class="crr-card__title">Sign-off</h2></header>
                <ul class="crr-acks">
                    @foreach ($t['acknowledgements'] as $ack)
                        <li><span @class(['crr-acks__box', 'is-on' => $initials->has($ack['key'])])>@if ($initials->has($ack['key']))<x-filament::icon icon="heroicon-m-check" />@endif</span>{{ $ack['text'] }}</li>
                    @endforeach
                </ul>
                <div class="crr-fields crr-fields--2">
                    <x-agreement.field label="Renter signature" :value="$renterSig ? $renterSig->signer_name.' · '.$renterSig->signed_at->format('M j g:i A') : 'Waiting'" :muted="! $renterSig" />
                    <x-agreement.field label="Rental clerk signature" :value="$clerkSig ? $clerkSig->signer_name.' · signed' : auth()->user()?->name.' · ready'" />
                    <x-agreement.field label="Checked out by" :value="$d['signoff']['checked_out_by'] ?? ($clerkSig?->signer_name ?? 'At pickup')" />
                    <x-agreement.field label="Checked in by" :value="$d['signoff']['checked_in_by'] ?? 'At return'" muted />
                </div>
            </section>
        </div>
    </div>

    <section class="crr-card" id="rules">
        <header class="crr-card__head"><span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-document-text" /></span><h2 class="crr-card__title">Terms the renter agrees to (paper page 2)</h2></header>
        <p class="crr-card__note">The renter initials each section on the iPad. Short summaries shown here; the full text prints on the PDF.
            @unless ($a->template->isApproved()) <x-policy-label :status="\App\Domain\Settings\SettingStatus::NeedsClientApproval" /> @endunless
        </p>
        <div class="crr-terms">
            @foreach ($t['terms'] as $term)
                @php $mark = $initials->get('term_'.$term['number']); @endphp
                <div class="crr-term">
                    <div class="crr-term__head">
                        <p class="crr-term__title">{{ $term['number'] }}. {{ $term['title'] }}</p>
                        <span @class(['crr-term__initials', 'is-done' => $mark])>{{ $mark ? $initialsText : 'Initials' }}</span>
                    </div>
                    <p class="crr-term__summary">{{ $term['summary'] }}</p>
                    @if ($term['pending'])
                        <p class="crr-term__policy">Exact wording: <x-policy-label :status="\App\Domain\Settings\SettingStatus::PolicyPending" /></p>
                    @endif
                </div>
            @endforeach
        </div>
        <p class="crr-law-note"><x-filament::icon icon="heroicon-o-flag" />Printed on the PDF: "{{ $t['law_enforcement_notice'] }}"</p>
    </section>
</x-filament-panels::page>
