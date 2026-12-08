@php
    use App\Enums\SignatureRole;
    /** @var \App\Models\Agreement $a */
    $a = $this->record;
    $d = $this->data();
    $r = $a->reservation;
    $ch = $d['charges'];
    $renterSig = $a->signature(SignatureRole::Renter);
    $first = $r->customer?->first_name ?? 'the renter';
    $stage = $a->stage();
    $statusBox = match (true) {
        $a->isSigned() => ['tone' => 'success', 'icon' => 'heroicon-o-check-circle', 'title' => 'Signed by '.$renterSig?->signer_name, 'sub' => $a->signed_at?->format('D, M j \a\t g:i A').' · '.$a->signed_channel?->label()],
        $a->opened_at !== null => ['tone' => 'warning', 'icon' => 'heroicon-o-pencil', 'title' => "Waiting for {$first} to sign", 'sub' => 'They opened it '.$a->opened_at->diffForHumans().' but did not finish.'],
        $a->sent_at !== null => ['tone' => 'info', 'icon' => 'heroicon-o-envelope', 'title' => "Waiting for {$first} to sign", 'sub' => 'Link sent '.$a->sent_at->diffForHumans().'. Not opened yet.'],
        default => ['tone' => 'warning', 'icon' => 'heroicon-o-pencil', 'title' => "Waiting for {$first} to sign", 'sub' => 'Sign on the iPad at the counter, or send a link.'],
    };
    $rules = [16 => 'Fuel', 15 => 'Mileage', 17 => 'Late return', 18 => 'Damage and cleaning'];
@endphp
<x-filament-panels::page>
    <div class="crr-two-col crr-two-col--agreement">
        {{-- Document preview --}}
        <div class="crr-doc-stage">
            <article class="crr-doc" data-test="document-preview">
                <header class="crr-doc__head">
                    <div>
                        <p class="crr-doc__brand">{{ $d['business']['name'] }}</p>
                        <p class="crr-doc__muted">{{ $d['business']['address'] }}</p>
                    </div>
                    <p class="crr-doc__number">RENTAL AGREEMENT<br>{{ $a->number }}</p>
                </header>

                <h3 class="crr-doc__section">Renter</h3>
                <dl class="crr-doc__rows">
                    <dt>Name</dt><dd>{{ trim($d['renter']['first_name'].' '.$d['renter']['last_name']) }}</dd>
                    <dt>Phone</dt><dd>{{ $d['renter']['phone'] ?? '—' }}</dd>
                    <dt>Driver’s license</dt><dd>{{ $d['renter']['verified'] ? 'Verified · details hidden' : 'Waiting for approval' }}</dd>
                    <dt>Additional driver</dt><dd>{{ $d['drivers'] === [] ? 'None' : collect($d['drivers'])->pluck('name')->join(', ') }}</dd>
                </dl>

                <h3 class="crr-doc__section">Vehicle and trip</h3>
                <dl class="crr-doc__rows">
                    <dt>Vehicle</dt><dd>{{ $d['vehicle'] ? $d['vehicle']['year_make'].' '.explode(' / ', $d['vehicle']['model_color'])[0].' · '.strtolower(explode(' / ', $d['vehicle']['model_color'])[1] ?? '') : $r->vehicleClass->name.' · car assigned at pickup' }}</dd>
                    <dt>Pickup</dt><dd>{{ $r->pickup_at->format('D, M j · g:i A') }}</dd>
                    <dt>Return</dt><dd>{{ $r->return_at->format('D, M j · g:i A') }}</dd>
                    <dt>Mileage out</dt><dd>{{ $d['mileage']['odometer_out'] ?? 'Filled in at pickup' }}</dd>
                    <dt>Fuel out</dt><dd>{{ $d['fuel']['out'] ?? 'Filled in at pickup' }}</dd>
                </dl>

                <h3 class="crr-doc__section">Charges</h3>
                <dl class="crr-doc__rows">
                    <dt>Vehicle · {{ $r->billable_days }} {{ str('day')->plural($r->billable_days) }}</dt><dd>{{ $ch['rental_amount'] }}</dd>
                    <dt>Add-ons</dt><dd><x-agreement.value :v="$ch['extras']" /></dd>
                    <dt>Taxes and fees</dt><dd><x-agreement.value :v="$ch['tax']" /></dd>
                    <dt>Security deposit</dt><dd><x-agreement.value :v="$ch['deposit']" /></dd>
                    <dt class="crr-doc__strong">Total</dt><dd class="crr-doc__strong">{{ $ch['total'] }}</dd>
                </dl>

                <h3 class="crr-doc__section">Rules the renter agrees to</h3>
                <dl class="crr-doc__rows">
                    @foreach ($rules as $n => $label)
                        <dt>{{ $label }}</dt><dd><x-policy-label :status="$this->ruleStatus($n)" /></dd>
                    @endforeach
                </dl>

                <div class="crr-doc__sign">
                    <div>
                        <div class="crr-doc__sign-box {{ $renterSig ? 'is-signed' : '' }}">{{ $renterSig ? $renterSig->signer_name : 'Sign here' }}</div>
                        <span class="crr-doc__muted">Renter signature</span>
                    </div>
                    <div>
                        <div class="crr-doc__sign-box {{ $renterSig ? 'is-signed' : '' }}">{{ $renterSig ? $renterSig->signed_at->format('M j, Y · g:i A') : 'Filled in when signed' }}</div>
                        <span class="crr-doc__muted">Date</span>
                    </div>
                </div>
            </article>
        </div>

        <div class="crr-list">
            <section class="crr-card">
                <header class="crr-card__head">
                    <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-pencil-square" /></span>
                    <h2 class="crr-card__title">Where it stands</h2>
                </header>
                <div class="crr-right-now__status crr-right-now__status--{{ $statusBox['tone'] }}" data-test="stage">
                    <x-filament::icon :icon="$statusBox['icon']" class="crr-right-now__status-icon" />
                    <div>
                        <p class="crr-right-now__status-title">{{ $statusBox['title'] }}</p>
                        <p class="crr-right-now__status-sub">{{ $statusBox['sub'] }}</p>
                    </div>
                </div>
                @if ($a->isOpen())
                    <a href="{{ \App\Filament\Resources\Agreements\AgreementResource::getUrl('sign', ['record' => $a]) }}" class="crr-big-btn crr-big-btn--primary">
                        <x-filament::icon icon="heroicon-o-device-tablet" />Sign on iPad now
                    </a>
                    @if (\App\Filament\Resources\Agreements\AgreementResource::onlineAllowed())
                        <button type="button" class="crr-big-btn crr-big-btn--secondary" wire:click="mountAction('resendLink')">
                            <x-filament::icon icon="heroicon-o-paper-airplane" />{{ $a->sent_at ? 'Resend link by email' : 'Send link by email' }}
                        </button>
                    @endif
                @elseif ($a->document)
                    <a href="{{ \App\Http\Controllers\Admin\DocumentController::url($a->document) }}" target="_blank" class="crr-big-btn crr-big-btn--secondary">
                        <x-filament::icon icon="heroicon-o-eye" />View signed PDF
                    </a>
                @endif
                <div class="crr-card__row">
                    <span class="crr-card__note">When renters sign</span>
                    <x-policy-label :status="$this->signingRuleStatus()" />
                </div>
            </section>

            <section class="crr-card">
                <header class="crr-card__head">
                    <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-clock" /></span>
                    <h2 class="crr-card__title">History</h2>
                </header>
                <ul class="crr-history">
                    @foreach ($this->history() as $e)
                        <li>
                            <span class="crr-history__icon"><x-filament::icon :icon="$e['icon']" /></span>
                            <div>
                                <p class="crr-history__title">{{ $e['title'] }}</p>
                                <p class="crr-history__when">{{ $e['when'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>

            <section class="crr-card">
                <p class="crr-privacy"><x-filament::icon icon="heroicon-o-lock-closed" class="crr-privacy__icon" />License details are masked on the agreement and the birth date never prints. Staff only see “Verified”.</p>
                @if ($a->content_hash)
                    <p class="crr-card__note crr-hash">Content hash: {{ $a->content_hash }}</p>
                @endif
            </section>
        </div>
    </div>
</x-filament-panels::page>
