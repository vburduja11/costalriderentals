@php
    /** @var \App\Filament\Resources\Inspections\Pages\RunInspection $this */
    $i = $this->record;
    $r = $i->reservation;
    $v = $i->vehicle;
    $first = $r->customer?->first_name ?? 'the renter';
    $return = $i->isReturn();
    $angles = \App\Enums\PhotoAngle::required();
    $done = $i->walkaroundCount();
    $next = $this->nextAngle();
    $chips = [1 => 'Photos', 2 => 'Miles & fuel', 3 => 'Quick check', 4 => 'Damage', 5 => 'Sign'];
    $fuelOptions = [0 => 'Empty', 2 => '¼', 4 => '½', 6 => '¾', 8 => 'Full'];
    $closeUrl = \App\Filament\Resources\Inspections\InspectionResource::getUrl();
    $compareAngle = $angles[$this->compareIndex] ?? $angles[0];
    $pickup = $this->pickup();
    $comparedAll = $return && collect($angles)->every(fn ($a) => $i->photoFor($a)?->compare_result !== null);
    $issueCount = $i->results->whereNotIn('result', ['ok', 'good'])->count();
@endphp
<div class="crr-sign crr-insp" data-test="inspection-step-{{ $finished ? 'done' : $step }}">
    <header class="crr-sign__bar">
        <a href="{{ $closeUrl }}" class="crr-sign__close" aria-label="Close and save for later">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6L6 18" stroke-linecap="round" /></svg>
        </a>
        <div class="crr-sign__who">
            <p class="crr-sign__title">{{ $i->type->label() }} inspection · {{ $v ? $v->make.' '.$v->model : 'Car' }}</p>
            <p class="crr-sign__sub">{{ $r->customer?->fullName() }} · #{{ $r->number }}</p>
        </div>
        @unless ($finished)
            <ol class="crr-sign__chips" aria-label="Steps">
                @foreach ($chips as $n => $label)
                    <li @class(['is-done' => $n < $step, 'is-now' => $n === $step]) @if ($n === $step) aria-current="step" @endif>
                        {{ $n < $step ? '✓ '.$label : $n.'. '.$label }}
                    </li>
                @endforeach
            </ol>
        @endunless
    </header>

    <main class="crr-sign__body">
        @error('inspection')<p class="crr-sign__error" role="alert">{{ $message }}</p>@enderror

        @if ($finished)
            <div class="crr-sign__done" data-test="inspection-finished">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="crr-sign__done-icon"><circle cx="12" cy="12" r="9" /><path d="M8 12.5l2.5 2.5L16 9.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                <h1 class="crr-sign__h1">Inspection finished</h1>
                <p class="crr-sign__lead">{{ $return ? 'The car is checked in. Review the return to add any charges.' : 'All set. Hand '.$first.' the keys.' }}</p>
                <div class="crr-insp__done-actions">
                    @if ($url = $this->reportUrl())
                        <a href="{{ $url }}" target="_blank" class="crr-sign__btn crr-sign__btn--ghost">View report (PDF)</a>
                    @endif
                    <a href="{{ $return ? \App\Filament\Resources\Inspections\InspectionResource::getUrl('view', ['record' => $i]) : $closeUrl }}" class="crr-sign__btn">{{ $return ? 'Review the return' : 'Back to inspections' }}</a>
                </div>
            </div>

        {{-- 1 · Photos ─────────────────────────────────────────── --}}
        @elseif ($step === 1)
            <h1 class="crr-sign__h1">Take 8 photos around the car</h1>
            <p class="crr-sign__lead">Walk around and tap each box. The app tells you which angle is next.</p>
            <div class="crr-insp__photos">
                @foreach ($angles as $angle)
                    @php $photo = $i->photoFor($angle); $isNext = $next === $angle; @endphp
                    <label @class(['crr-insp__tile', 'is-done' => $photo, 'is-next' => $isNext]) data-test="photo-{{ $angle->value }}">
                        <input type="file" accept="image/*" capture="environment" class="crr-insp__file" wire:model="shot"
                            x-on:click="$wire.shotAngle = '{{ $angle->value }}'" aria-label="{{ $angle->label() }} photo">
                        <span class="crr-insp__frame">
                            @if ($photo)
                                <img src="{{ $this->photoUrl($photo) }}" alt="{{ $angle->label() }}">
                                <span class="crr-insp__check" aria-hidden="true">✓</span>
                            @else
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="crr-insp__cam"><path d="M4 8h3l2-2.5h6L17 8h3v11H4z" stroke-linejoin="round" /><circle cx="12" cy="13" r="3.5" /></svg>
                                <span class="crr-insp__tap">{{ $isNext ? 'Next: tap here' : 'Tap to take' }}</span>
                            @endif
                        </span>
                        <span class="crr-insp__label">{{ $angle->label() }}</span>
                    </label>
                @endforeach
            </div>
            <p class="crr-insp__progress" wire:loading.remove wire:target="shot">{{ $done }} of 8 photos done</p>
            <p class="crr-insp__progress" wire:loading wire:target="shot">Saving photo…</p>
            @error('photos')<p class="crr-sign__error" role="alert">{{ $message }}</p>@enderror
            @error('shot')<p class="crr-sign__error" role="alert">{{ $message }}</p>@enderror

        {{-- 2 · Miles and fuel ─────────────────────────────────── --}}
        @elseif ($step === 2)
            <h1 class="crr-sign__h1">Mileage and fuel</h1>
            <p class="crr-sign__lead">Type the miles from the dashboard. The dashboard photo is saved as proof.</p>
            <div class="crr-insp__pair">
                <div class="crr-insp__card">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="crr-insp__card-icon"><path d="M4 16a8 8 0 1116 0" stroke-linecap="round" /><path d="M12 16l3.5-4.5" stroke-linecap="round" /></svg>
                    <label for="odometer" class="crr-insp__eyebrow">Miles on the car</label>
                    <input id="odometer" type="text" inputmode="numeric" autocomplete="off" wire:model="odometer" class="crr-insp__miles" placeholder="0" data-test="odometer">
                    @error('odometer')<p class="crr-sign__field-error">{{ $message }}</p>@else<p class="crr-insp__ok">Typed by staff · photo saved as proof</p>@enderror
                    @if ($return && $pickup?->odometer !== null)<p class="crr-sign__hint">At pickup: {{ number_format($pickup->odometer) }} miles</p>@endif
                </div>
                <div class="crr-insp__card">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" class="crr-insp__card-icon"><path d="M5 20V5a1 1 0 011-1h7a1 1 0 011 1v15M4 20h11M14 9h2a2 2 0 012 2v5a1.5 1.5 0 003 0V9l-3-3" stroke-linejoin="round" /><path d="M7 8h5" /></svg>
                    <p class="crr-insp__eyebrow">Fuel level</p>
                    <div class="crr-insp__fuel" role="radiogroup" aria-label="Fuel level">
                        @foreach ($fuelOptions as $eighths => $label)
                            <button type="button" role="radio" aria-checked="{{ $fuel === $eighths ? 'true' : 'false' }}" wire:click="setFuel({{ $eighths }})"
                                @class(['crr-insp__fuel-btn', 'is-on' => $fuel === $eighths]) data-test="fuel-{{ $eighths }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    @error('fuel')<p class="crr-sign__field-error">{{ $message }}</p>@else<p class="crr-sign__hint">Tap one</p>@enderror
                    @if ($return && $pickup?->fuel_eighths !== null)<p class="crr-sign__hint">At pickup: {{ \App\Models\Inspection::fuelLabel($pickup->fuel_eighths, true) }}</p>@endif
                </div>
            </div>

        {{-- 3 · Quick check ────────────────────────────────────── --}}
        @elseif ($step === 3)
            <h1 class="crr-sign__h1">Is everything working?</h1>
            <p class="crr-sign__lead">Lights, brakes, tires, fluids, spare tire and seatbelts (the 15 checks from the paper form).</p>
            <div class="crr-insp__pair">
                <button type="button" wire:click="chooseAllGood(true)" @class(['crr-insp__choice crr-insp__choice--good', 'is-on' => $allGood === true]) data-test="all-good">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><circle cx="12" cy="12" r="9" /><path d="M8.5 12.5l2.4 2.4 4.6-5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                    <strong>Yes, all good</strong><span>Marks all 15 checks OK</span>
                </button>
                <button type="button" wire:click="chooseAllGood(false)" @class(['crr-insp__choice crr-insp__choice--wrong', 'is-on' => $allGood === false]) data-test="something-wrong">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><path d="M14.7 6.3a4 4 0 00-5.4 5.2L4 16.8V20h3.2l5.3-5.3a4 4 0 005.2-5.4l-2.4 2.4-2.2-.6-.6-2.2z" stroke-linejoin="round" /></svg>
                    <strong>Something is wrong</strong><span>Pick only what needs fixing</span>
                </button>
            </div>
            @if ($allGood === true)
                <p class="crr-insp__note">✓ All good selected. Body, glass, tires and the rest are saved as “Good”.</p>
            @elseif ($allGood === false)
                <div class="crr-insp__lists">
                    <section class="crr-insp__list">
                        <h2>Safety and mechanical checks</h2>
                        @foreach ($this->items('check') as $item)
                            @php $res = $issues[$item->key]['result'] ?? 'ok'; @endphp
                            <div class="crr-insp__row" wire:key="check-{{ $item->key }}">
                                <span>{{ $item->label }}</span>
                                <span class="crr-insp__seg">
                                    @foreach (['ok' => 'OK', 'issue' => 'Fix', 'na' => 'N/A'] as $val => $lbl)
                                        <button type="button" wire:click="setIssue('{{ $item->key }}', '{{ $val }}')" @class(['is-on' => $res === $val, 'is-bad' => $val === 'issue'])>{{ $lbl }}</button>
                                    @endforeach
                                </span>
                            </div>
                            @if ($res === 'issue')
                                <input type="text" wire:model="issues.{{ $item->key }}.remarks" class="crr-sign__input crr-insp__remark" placeholder="What is wrong?">
                            @endif
                        @endforeach
                    </section>
                    <section class="crr-insp__list">
                        <h2>Condition</h2>
                        @foreach ($this->items('condition') as $item)
                            @php $res = $issues[$item->key]['result'] ?? 'good'; @endphp
                            <div class="crr-insp__row" wire:key="cond-{{ $item->key }}">
                                <span>{{ $item->label }}</span>
                                <span class="crr-insp__seg">
                                    @foreach (['good' => 'Good', 'fair' => 'Fair', 'poor' => 'Poor'] as $val => $lbl)
                                        <button type="button" wire:click="setIssue('{{ $item->key }}', '{{ $val }}')" @class(['is-on' => $res === $val, 'is-bad' => $val !== 'good'])>{{ $lbl }}</button>
                                    @endforeach
                                </span>
                            </div>
                            @if ($res !== 'good')
                                <div class="crr-insp__remark-row">
                                    <input type="text" wire:model="issues.{{ $item->key }}.remarks" class="crr-sign__input" placeholder="Remarks">
                                    <input type="text" inputmode="decimal" wire:model="issues.{{ $item->key }}.cost" class="crr-sign__input" placeholder="Cost to fix ($)">
                                </div>
                            @endif
                        @endforeach
                    </section>
                </div>
            @endif
            @error('checks')<p class="crr-sign__error" role="alert">{{ $message }}</p>@enderror

        {{-- 4 · Return: compare with pickup ────────────────────── --}}
        @elseif ($step === 4 && $return && ! $addingDamage)
            @php $then = $pickup?->photoFor($compareAngle); $now = $i->photoFor($compareAngle); $verdict = $now?->compare_result; @endphp
            <h1 class="crr-sign__h1">Does it look the same as at pickup?</h1>
            <p class="crr-sign__lead">{{ $compareAngle->label() }} · photo {{ $this->compareIndex + 1 }} of 8.</p>
            <div class="crr-insp__compare">
                <figure>
                    <figcaption class="crr-insp__then">Pickup · {{ $pickup?->completed_at?->tz(config('app.timezone'))->format('M j') }}</figcaption>
                    @if ($then)<img src="{{ $this->photoUrl($then) }}" alt="At pickup: {{ $compareAngle->label() }}">@else<div class="crr-insp__nophoto">No pickup photo</div>@endif
                </figure>
                <figure>
                    <figcaption class="crr-insp__now">Now · Today</figcaption>
                    @if ($now)<img src="{{ $this->photoUrl($now) }}" alt="Now: {{ $compareAngle->label() }}">@else<div class="crr-insp__nophoto">No photo yet</div>@endif
                </figure>
            </div>
            <div class="crr-insp__compare-actions">
                <button type="button" wire:click="compare('same')" @class(['crr-sign__btn', 'is-picked' => $verdict === 'same']) data-test="same">✓ Same as before</button>
                <button type="button" wire:click="compare('new_damage')" @class(['crr-sign__btn crr-insp__btn-danger', 'is-picked' => $verdict === 'new_damage']) data-test="new-damage">⚠ New damage</button>
            </div>
            @if ($i->newDamages()->isNotEmpty())
                <p class="crr-insp__note crr-insp__note--warn">{{ $i->newDamages()->count() }} new damage marked: {{ $i->newDamages()->map->summary()->join('; ') }}</p>
            @endif
            @error('compare')<p class="crr-sign__error" role="alert">{{ $message }}</p>@enderror
            @error('damage')<p class="crr-sign__error" role="alert">{{ $message }}</p>@enderror

        {{-- 4 · Damage diagram (pickup, or marking new damage on return) --}}
        @elseif ($step === 4)
            <h1 class="crr-sign__h1">{{ $return ? 'Mark the new damage' : 'Any new damage?' }}</h1>
            <p class="crr-sign__lead">Tap the car where you see a scratch or dent. Damage from before is already marked.</p>
            <div class="crr-insp__damage">
                <div class="crr-insp__diagram">
                    <span class="crr-insp__front">FRONT →</span>
                    <svg viewBox="0 0 500 250" class="crr-insp__car" data-test="diagram"
                        x-on:click="const b = $el.getBoundingClientRect(); $wire.placeDamage(((($event.clientX - b.left) / b.width) * 100).toFixed(2), ((($event.clientY - b.top) / b.height) * 100).toFixed(2))">
                        <rect x="70" y="22" width="60" height="22" rx="8" class="crr-insp__wheel" /><rect x="330" y="22" width="60" height="22" rx="8" class="crr-insp__wheel" />
                        <rect x="70" y="206" width="60" height="22" rx="8" class="crr-insp__wheel" /><rect x="330" y="206" width="60" height="22" rx="8" class="crr-insp__wheel" />
                        <rect x="20" y="42" width="460" height="166" rx="83" class="crr-insp__body" />
                        <rect x="300" y="70" width="80" height="110" rx="18" class="crr-insp__glass" />
                        <rect x="110" y="76" width="60" height="98" rx="14" class="crr-insp__glass" />
                        @foreach ($this->knownDamage() as $d)
                            <circle cx="{{ $d->x_pct * 5 }}" cy="{{ $d->y_pct * 2.5 }}" r="10" class="crr-insp__dot crr-insp__dot--old"><title>{{ $d->summary() }}</title></circle>
                        @endforeach
                        @foreach ($i->damages as $d)
                            <circle cx="{{ $d->x_pct * 5 }}" cy="{{ $d->y_pct * 2.5 }}" r="11" class="crr-insp__dot crr-insp__dot--new"><title>{{ $d->summary() }}</title></circle>
                        @endforeach
                        @if ($addingDamage && $damageX !== null)
                            <circle cx="{{ $damageX * 5 }}" cy="{{ $damageY * 2.5 }}" r="13" class="crr-insp__dot crr-insp__dot--placing" />
                        @endif
                    </svg>
                </div>
                <div class="crr-insp__side">
                    @if ($addingDamage)
                        <div class="crr-insp__form" data-test="damage-form">
                            @if ($damageX === null)
                                <p class="crr-insp__eyebrow">Tap the car where it is</p>
                            @else
                                <p class="crr-insp__eyebrow">{{ ucfirst(\App\Filament\Resources\Inspections\Pages\RunInspection::viewFor($damageX, $damageY)) }} · what is it?</p>
                                <div class="crr-insp__types">
                                    @foreach ($this->damageTypes() as $val => $lbl)
                                        <button type="button" wire:click="$set('damageType', '{{ $val }}')" @class(['is-on' => $damageType === $val])>{{ $lbl }}</button>
                                    @endforeach
                                </div>
                                <input type="text" wire:model="damageNote" class="crr-sign__input" placeholder="Note (e.g. 3 inch scratch on bumper)" data-test="damage-note">
                                <label class="crr-sign__btn crr-sign__btn--ghost crr-insp__photo-btn">
                                    <input type="file" accept="image/*" capture="environment" class="crr-insp__file" wire:model="damageShot">
                                    {{ $damageShot ? '✓ Photo added' : 'Take a close-up photo' }}
                                </label>
                                <div class="crr-insp__form-actions">
                                    <button type="button" class="crr-sign__btn crr-sign__btn--ghost" wire:click="cancelDamage">Cancel</button>
                                    <button type="button" class="crr-sign__btn" wire:click="saveDamage" data-test="save-damage">Save damage</button>
                                </div>
                            @endif
                        </div>
                    @else
                        @foreach ($this->knownDamage()->take(3) as $d)
                            <div class="crr-insp__known">
                                <span class="crr-insp__known-dot"></span>
                                <span><strong>Already noted</strong><small>{{ $d->summary() }} · {{ $d->inspection->completed_at?->tz(config('app.timezone'))->format('M j') }}</small></span>
                            </div>
                        @endforeach
                        @foreach ($i->damages as $d)
                            <div class="crr-insp__known crr-insp__known--new">
                                <span class="crr-insp__known-dot"></span>
                                <span><strong>{{ $return ? 'New damage' : 'Marked now' }}</strong><small>{{ $d->summary() }}</small></span>
                                <button type="button" wire:click="removeDamage({{ $d->id }})" class="crr-insp__remove" aria-label="Remove">✕</button>
                            </div>
                        @endforeach
                        @unless ($return)
                            <button type="button" class="crr-sign__btn crr-insp__wide" wire:click="damageDone(true)" data-test="no-new-damage">
                                {{ $i->damages->isEmpty() ? '✓ No new damage' : '✓ Done marking damage' }}
                            </button>
                        @endunless
                        <button type="button" class="crr-sign__btn crr-insp__btn-danger crr-insp__wide" wire:click="$set('addingDamage', true)" data-test="add-damage">📷 Add damage + photo</button>
                        <p class="crr-sign__hint">On return, the app shows the pickup photos side by side.</p>
                    @endif
                    @error('damage')<p class="crr-sign__field-error">{{ $message }}</p>@enderror
                </div>
            </div>

        {{-- 5 · Sign ───────────────────────────────────────────── --}}
        @else
            <h1 class="crr-sign__h1">Hand the iPad to {{ $first }}</h1>
            <p class="crr-sign__lead">They check the summary and sign. You are signed in, so your name is added for you.</p>
            <div class="crr-sign__split">
                <dl class="crr-insp__summary">
                    <div><dt>✓ Photos</dt><dd>{{ $done }} taken</dd></div>
                    <div><dt>✓ Miles</dt><dd>{{ $i->odometer !== null ? number_format($i->odometer) : '—' }}</dd></div>
                    <div><dt>✓ Fuel</dt><dd>{{ \App\Models\Inspection::fuelLabel($i->fuel_eighths, true) }}</dd></div>
                    <div><dt>✓ Checks</dt><dd>{{ $issueCount === 0 ? 'All good' : $issueCount.' to fix' }}</dd></div>
                    <div><dt>✓ New damage</dt><dd>{{ ($return ? $i->newDamages()->count() : $i->damages->count()) ?: 'None' }}</dd></div>
                </dl>
                <div class="crr-sign__panel">
                    <x-signature-pad :hint="$first.', sign here'" :sub="'“'.\App\Domain\Inspections\Actions\CompleteInspection::CONSENT.'”'" />
                    @error('signature')<p class="crr-sign__field-error">{{ $message }}</p>@enderror
                    <label for="signer" class="crr-sign__label">Renter’s full name</label>
                    <input id="signer" type="text" wire:model="signerName" class="crr-sign__input" data-test="signer-name">
                    @error('signerName')<p class="crr-sign__field-error">{{ $message }}</p>@enderror
                </div>
            </div>
        @endif
    </main>

    @unless ($finished)
        <footer class="crr-sign__foot">
            @if ($step > 1 || ($step === 4 && $addingDamage))
                <button type="button" class="crr-sign__btn crr-sign__btn--ghost" wire:click="{{ $addingDamage ? 'cancelDamage' : 'back' }}" data-test="back">‹ Back</button>
            @endif
            @if ($step === 4 && $return && ! $addingDamage)
                <span class="crr-sign__count">Photo {{ $this->compareIndex + 1 }} of 8</span>
                @if ($comparedAll)
                    <button type="button" class="crr-sign__btn" wire:click="damageDone" data-test="next">→ Next: sign</button>
                @else
                    <button type="button" class="crr-sign__btn crr-sign__btn--ghost" wire:click="nextPhoto" data-test="next-photo">› Next photo</button>
                @endif
            @else
                <span class="crr-sign__count">Step {{ $step }} of 5</span>
                @php
                    [$method, $label, $test] = match ($step) {
                        1 => ['photosDone', '→ Next: miles & fuel', 'next'],
                        2 => ['milesDone', '→ Next: quick check', 'next'],
                        3 => ['checksDone', '→ Next: damage', 'next'],
                        4 => ['damageDone(true)', '→ Next: sign', 'next'],
                        default => ['finish', '✓ Finish inspection', 'finish'],
                    };
                @endphp
                <button type="button" class="crr-sign__btn" wire:click="{{ $method }}" wire:loading.attr="disabled" data-test="{{ $test }}" @disabled($step === 4 && $addingDamage)>{{ $label }}</button>
            @endif
        </footer>
    @endunless
</div>
