@php
    /**
     * The signing flow (counter iPad and online link). Livewire state lives in App\Livewire\Concerns\SignsAgreement.
     *
     * @var \App\Models\Agreement $agreement
     * @var bool $online
     * @var string|null $closeUrl
     * @var string|null $pdfUrl
     */
    $r = $agreement->reservation;
    $terms = $this->signingTerms();
    $first = $r->customer?->first_name ?? 'there';
    $car = $r->vehicle ? "{$r->vehicle->make} {$r->vehicle->model}" : $r->vehicleClass->name;
    $count = count($terms['terms']);
    $done = count($initialedAt);
    $chips = [1 => 'Hello', 2 => 'Rules', 3 => 'Sign'];
    $pendingStatus = \App\Domain\Settings\SettingStatus::PolicyPending;
@endphp
<div class="crr-sign" data-test="signing">
    <header class="crr-sign__bar">
        @if ($closeUrl)
            <a href="{{ $closeUrl }}" class="crr-sign__close" aria-label="Close">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 6l12 12M18 6L6 18" stroke-linecap="round" /></svg>
            </a>
        @endif
        <div class="crr-sign__who">
            <p class="crr-sign__title">Rental agreement · {{ $car }}</p>
            <p class="crr-sign__sub">{{ $r->customer?->fullName() }} · #{{ $r->number }}</p>
        </div>
        <ol class="crr-sign__chips">
            @foreach ($chips as $n => $label)
                <li @class(['is-done' => $step > $n, 'is-now' => $step === $n])>@if ($step > $n)✓ @else{{ $n }}. @endif{{ $label }}</li>
            @endforeach
        </ol>
    </header>

    <main class="crr-sign__body">
        @if ($error)
            <p class="crr-sign__error" role="alert">{{ $error }}</p>
        @endif

        @if ($step === 1)
            <h1 class="crr-sign__h1">{{ $online ? "Hi {$first}, let’s sign your rental agreement" : "Hand the iPad to {$first}" }}</h1>
            <p class="crr-sign__lead">Check your trip, then read the 10 rules and initial each one. It takes about two minutes.</p>
            <div class="crr-sign__split">
                <dl class="crr-sign__summary">
                    <dt>Car</dt><dd>{{ $car }}</dd>
                    <dt>Pickup</dt><dd>{{ $r->pickup_at->format('D, M j · g:i A') }}</dd>
                    <dt>Return</dt><dd>{{ $r->return_at->format('D, M j · g:i A') }}</dd>
                    <dt>Total</dt><dd>{{ \App\Support\Money::format($r->total_cents) }}</dd>
                    <dt>Paid</dt><dd>{{ \App\Support\Money::format($r->paid_cents) }}</dd>
                </dl>
                <div class="crr-sign__panel">
                    <label for="sign-initials" class="crr-sign__label">Your initials</label>
                    <input id="sign-initials" type="text" wire:model="initials" maxlength="4" autocomplete="off" autocapitalize="characters" class="crr-sign__input crr-sign__input--initials" data-test="initials">
                    @error('initials')<p class="crr-sign__field-error">{{ $message }}</p>@enderror
                    <p class="crr-sign__hint">You’ll tap these next to each rule to show you read it.</p>
                </div>
            </div>
        @elseif ($step === 2)
            <h1 class="crr-sign__h1">Read each rule and tap to initial</h1>
            <p class="crr-sign__lead" aria-live="polite">{{ $done }} of {{ $count }} initialed</p>
            <div class="crr-sign__terms">
                @foreach ($terms['terms'] as $term)
                    @php $on = isset($initialedAt['term_'.$term['number']]); @endphp
                    <article @class(['crr-sign__term', 'is-on' => $on])>
                        <div>
                            <h2 class="crr-sign__term-title">{{ $term['number'] }}. {{ $term['title'] }}</h2>
                            <p class="crr-sign__term-body">{{ $term['body'] }}</p>
                            @if ($term['pending'])
                                <p class="crr-sign__term-note">Exact wording: @if ($online)<x-site.policy-label :status="$pendingStatus" label="Being finalized" />@else<x-policy-label :status="$pendingStatus" />@endif</p>
                            @endif
                        </div>
                        <button type="button" wire:click="initial({{ $term['number'] }})" class="crr-sign__initial" aria-pressed="{{ $on ? 'true' : 'false' }}" data-test="initial-{{ $term['number'] }}">
                            {{ $on ? $initials.' ✓' : 'Tap to initial' }}
                        </button>
                    </article>
                @endforeach
            </div>
            @error('terms')<p class="crr-sign__field-error">{{ $message }}</p>@enderror
        @elseif ($step === 3)
            <h1 class="crr-sign__h1">Last step: agree and sign</h1>
            <div class="crr-sign__split">
                <div class="crr-sign__acks">
                    @foreach ($terms['acknowledgements'] as $ack)
                        <label class="crr-sign__ack">
                            <input type="checkbox" wire:model.live="acknowledged.{{ $ack['key'] }}" data-test="{{ $ack['key'] }}">
                            <span>{{ $ack['text'] }}</span>
                        </label>
                    @endforeach
                    @error('acknowledged')<p class="crr-sign__field-error">{{ $message }}</p>@enderror
                    <p class="crr-sign__law">{{ $terms['law_enforcement_notice'] }}</p>
                </div>
                <div class="crr-sign__panel">
                    <div class="crr-sign__pad" wire:ignore x-data="{
                            ctx: null, drawing: false, has: false,
                            init() {
                                const c = this.$refs.canvas, ratio = Math.max(window.devicePixelRatio || 1, 1);
                                c.width = c.offsetWidth * ratio; c.height = c.offsetHeight * ratio;
                                this.ctx = c.getContext('2d'); this.ctx.scale(ratio, ratio);
                                this.ctx.lineWidth = 2.6; this.ctx.lineCap = 'round'; this.ctx.lineJoin = 'round'; this.ctx.strokeStyle = '#0b1b33';
                            },
                            point(e) { const b = this.$refs.canvas.getBoundingClientRect(); return [e.clientX - b.left, e.clientY - b.top]; },
                            down(e) { this.drawing = true; this.$refs.canvas.setPointerCapture(e.pointerId); const [x, y] = this.point(e); this.ctx.beginPath(); this.ctx.moveTo(x, y); },
                            move(e) { if (! this.drawing) return; const [x, y] = this.point(e); this.ctx.lineTo(x, y); this.ctx.stroke(); this.has = true; },
                            up() { if (! this.drawing) return; this.drawing = false; if (this.has) $wire.set('signature', this.$refs.canvas.toDataURL('image/png'), false); },
                            clear() { this.ctx.clearRect(0, 0, this.$refs.canvas.width, this.$refs.canvas.height); this.has = false; $wire.set('signature', '', false); },
                        }">
                        <canvas x-ref="canvas" class="crr-sign__canvas" aria-label="Signature pad: sign with your finger or mouse" role="img" data-test="signature-pad"
                            x-on:pointerdown.prevent="down($event)" x-on:pointermove.prevent="move($event)" x-on:pointerup="up()" x-on:pointerleave="up()"></canvas>
                        <p class="crr-sign__pad-hint" x-show="! has">{{ $first }}, sign here</p>
                        <button type="button" class="crr-sign__clear" x-show="has" x-on:click="clear()">Clear</button>
                    </div>
                    @error('signature')<p class="crr-sign__field-error">{{ $message }}</p>@enderror
                    <label for="sign-name" class="crr-sign__label">Full name</label>
                    <input id="sign-name" type="text" wire:model="signerName" autocomplete="name" class="crr-sign__input" data-test="signer-name">
                    @error('signerName')<p class="crr-sign__field-error">{{ $message }}</p>@enderror
                    <p class="crr-sign__hint">{{ $terms['consent_text'] }}@unless ($online) The rental clerk is signed in, so their name is added for them.@endunless</p>
                </div>
            </div>
        @else
            <div class="crr-sign__done" data-test="signed">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="crr-sign__done-icon"><circle cx="12" cy="12" r="9" /><path d="M8 12.5l2.5 2.5L16 9.5" stroke-linecap="round" stroke-linejoin="round" /></svg>
                <h1 class="crr-sign__h1">Signed. Thank you, {{ $first }}!</h1>
                <p class="crr-sign__lead">{{ $online ? 'We’ll have the car ready. Bring your driver’s license to pickup.' : 'Please hand the iPad back to the counter.' }}</p>
                @if ($pdfUrl)
                    <a href="{{ $pdfUrl }}" target="_blank" class="crr-sign__btn crr-sign__btn--ghost">View the signed agreement (PDF)</a>
                @else
                    <p class="crr-sign__hint">The signed PDF is being prepared. {{ $online ? 'A copy is kept with your booking.' : '' }}</p>
                @endif
            </div>
        @endif
    </main>

    @if ($step < 4)
        <footer class="crr-sign__foot">
            @if ($step > 1)
                <button type="button" wire:click="back" class="crr-sign__btn crr-sign__btn--ghost">‹ Back</button>
            @else
                <span></span>
            @endif
            <span class="crr-sign__count">Step {{ $step }} of 3</span>
            @if ($step === 1)
                <button type="button" wire:click="startTerms" class="crr-sign__btn" data-test="next">Read the rules</button>
            @elseif ($step === 2)
                <button type="button" wire:click="toSignature" class="crr-sign__btn" @disabled($done < $count) data-test="next">Continue to sign</button>
            @else
                <button type="button" wire:click="sign" wire:loading.attr="disabled" class="crr-sign__btn" data-test="sign">Sign agreement</button>
            @endif
        </footer>
    @endif
</div>
