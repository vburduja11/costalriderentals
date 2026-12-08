@php
    /** @var \App\Filament\Resources\Inspections\Pages\ViewInspection $this */
    use App\Models\Inspection;
    use App\Support\Money;
    $i = $this->record;
    $return = $i->isReturn();
    $c = $return && $i->isCompleted() ? $this->charges() : null;
    $pickup = $this->pickup();
    $issues = $i->results->whereNotIn('result', ['ok', 'good']);
    $damages = $return ? $i->newDamages() : $i->damages;
    $tz = config('app.timezone');
    $tiles = [
        ['label' => 'Mileage', 'value' => $c ? ($c['miles']['driven'] !== null ? number_format($c['miles']['driven']).' mi driven' : '—') : ($i->odometer !== null ? number_format($i->odometer).' mi' : '—'),
            'sub' => $c ? number_format((int) $c['miles']['out']).' → '.number_format((int) $c['miles']['in']) : 'Odometer at pickup'],
        ['label' => 'Fuel', 'value' => $c ? Inspection::fuelLabel($c['fuel']['out'], true).' → '.Inspection::fuelLabel($c['fuel']['in'], true) : Inspection::fuelLabel($i->fuel_eighths, true),
            'sub' => $c && $c['fuel']['missing'] > 0 ? $c['fuel']['missing'].'/8 tank missing' : 'Tank level'],
        ['label' => 'Photos', 'value' => $return ? (($pickup?->walkaroundCount() ?? 0).' and '.$i->walkaroundCount()) : $i->walkaroundCount().' of 8', 'sub' => $return ? 'Pickup and return' : 'Walk-around'],
        ['label' => 'Damage', 'value' => $damages->isEmpty() ? 'None' : $damages->count().' '.($return ? 'new' : 'marked'), 'sub' => $return ? 'Compared with pickup' : 'Before the rental', 'tone' => $return && $damages->isNotEmpty() ? 'danger' : null],
    ];
@endphp
<x-filament-panels::page>
    <div class="crr-insp-view">
        <div class="crr-insp-view__tiles">
            @foreach ($tiles as $t)
                <div @class(['crr-insp-view__tile', 'is-danger' => ($t['tone'] ?? null) === 'danger'])>
                    <span class="crr-insp-view__tile-label">{{ $t['label'] }}</span>
                    <span class="crr-insp-view__tile-value">{{ $t['value'] }}</span>
                    <span class="crr-insp-view__tile-sub">{{ $t['sub'] }}</span>
                </div>
            @endforeach
        </div>

        <div class="crr-two-col crr-two-col--wide-left">
            <div class="crr-insp-view__col">
                <section class="crr-card" data-test="photos">
                    <div class="crr-card__head crr-card__head--split">
                        <h2 class="crr-card__title">{{ $return ? 'Pickup and return photos' : 'Photos' }}</h2>
                        @if ($return)<span class="crr-card__note">Left: pickup · Right: return</span>@endif
                    </div>
                    <div @class(['crr-insp-view__photos', 'is-compare' => $return])>
                        @foreach ($this->photoRows() as $row)
                            <figure class="crr-insp-view__photo">
                                <figcaption>{{ $row['angle']->label() }}
                                    @if ($row['verdict'] === 'new_damage')<x-status-badge tone="danger" icon="heroicon-o-exclamation-triangle">New damage</x-status-badge>@elseif ($row['verdict'] === 'same')<span class="crr-card__note">Same as pickup</span>@endif
                                </figcaption>
                                <div class="crr-insp-view__pair">
                                    @if ($return)
                                        @if ($row['then'])<img src="{{ $row['then'] }}" alt="Pickup {{ $row['angle']->label() }}" loading="lazy">@else<span class="crr-insp-view__empty">No photo</span>@endif
                                    @endif
                                    @if ($row['now'])<img src="{{ $row['now'] }}" alt="{{ $row['angle']->label() }}" loading="lazy">@else<span class="crr-insp-view__empty">No photo</span>@endif
                                </div>
                            </figure>
                        @endforeach
                    </div>
                </section>

                <section class="crr-card" data-test="checks">
                    <div class="crr-card__head crr-card__head--split">
                        <h2 class="crr-card__title">Checks and condition</h2>
                        <span class="crr-card__note">15 checks · 14 condition areas (paper page 3)</span>
                    </div>
                    @if ($i->results->isEmpty())
                        <p class="crr-card__note">Not checked yet.</p>
                    @elseif ($issues->isEmpty())
                        <p class="crr-insp-view__ok">✓ All good: every check OK and every area Good.</p>
                    @else
                        <ul class="crr-insp-view__issues">
                            @foreach ($issues as $res)
                                <li><strong>{{ $res->item->label }}</strong> · {{ ['issue' => 'Needs fixing', 'na' => 'N/A', 'fair' => 'Fair', 'poor' => 'Poor'][$res->result] ?? $res->result }}
                                    @if ($res->remarks) · {{ $res->remarks }}@endif
                                    @if ($res->recondition_cents) · {{ Money::format($res->recondition_cents) }}@endif</li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="crr-card__row"><span>Total reconditioning costs</span><strong>{{ Money::format($i->reconditioning_cents) }}</strong></div>
                </section>
            </div>

            <div class="crr-insp-view__col">
                <section class="crr-card" data-test="damage">
                    <div class="crr-card__head"><h2 class="crr-card__title">{{ $return ? 'Damage found' : 'Damage noted at pickup' }}</h2></div>
                    @forelse ($damages as $n => $d)
                        <div class="crr-insp-view__damage">
                            <span class="crr-insp-view__num">{{ $n + 1 }}</span>
                            <div class="crr-stack">
                                <span class="crr-person__name">{{ $d->summary() }}</span>
                                @if ($return)
                                    <span class="crr-person__sub">@if ($d->charge_cents !== null)Charge {{ Money::format($d->charge_cents) }}@else Damage charge: <x-policy-label :status="$this->ruleStatus(18)" />@endif</span>
                                @endif
                            </div>
                            @if ($photo = $d->photos->first())<img src="{{ $this->url($photo) }}" alt="Damage close-up" class="crr-insp-view__thumb">@endif
                        </div>
                    @empty
                        <p class="crr-insp-view__ok">✓ {{ $return ? 'No new damage. Same as at pickup.' : 'No damage marked.' }}</p>
                    @endforelse
                </section>

                @if ($c)
                    <section class="crr-card" data-test="return-charges">
                        <div class="crr-card__head crr-card__head--split">
                            <h2 class="crr-card__title">Return charges</h2>
                            @if ($i->charges_added_at)<x-status-badge tone="success" icon="heroicon-o-check-circle">Added to the bill</x-status-badge>@endif
                        </div>
                        <dl class="crr-insp-view__lines">
                            <div><dt>Miles driven</dt><dd>{{ $c['miles']['driven'] !== null ? number_format($c['miles']['driven']) : '—' }}
                                · allowed @if ($c['miles']['allowed'] !== null){{ number_format($c['miles']['allowed']) }}@else<x-policy-label :status="$this->ruleStatus(15)" />@endif</dd></div>
                            @forelse ($c['lines'] as $line)
                                <div>
                                    <dt>{{ $line['label'] }} <small>{{ $line['detail'] }}</small></dt>
                                    <dd>@if ($line['amount_cents'] !== null){{ Money::format($line['amount_cents']) }}@else<x-policy-label :status="$this->ruleStatus((int) $line['policy'])" />@endif</dd>
                                </div>
                            @empty
                                <div><dt>Nothing extra to charge</dt><dd>{{ Money::format(0) }}</dd></div>
                            @endforelse
                            <div class="crr-insp-view__total"><dt>Total</dt><dd>{{ Money::format($c['total_cents']) }}</dd></div>
                        </dl>
                    </section>
                @endif

                <section class="crr-card" data-test="signatures">
                    <div class="crr-card__head"><h2 class="crr-card__title">Signatures</h2></div>
                    @foreach ($this->signatureRows() as $label => $sig)
                        <div class="crr-card__row">
                            <span>{{ $label }}</span>
                            @if ($sig)
                                <x-status-badge tone="success" icon="heroicon-o-check-circle">{{ $sig->signer_name }} · {{ $sig->signed_at->tz($tz)->format('M j g:i A') }}</x-status-badge>
                            @else
                                <x-status-badge tone="warning" icon="heroicon-o-clock">Waiting</x-status-badge>
                            @endif
                        </div>
                    @endforeach
                </section>
            </div>
        </div>
    </div>
</x-filament-panels::page>
