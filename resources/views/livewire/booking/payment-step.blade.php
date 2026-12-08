@php
    use App\Enums\PaymentPlan;
    $class = $hold->vehicleClass;
    $due = $amounts[$plan] ?? $total;
    $depositText = $deposit === null ? 'to be confirmed' : $money($deposit);
    $holdWhen = match ($depositTiming) { 'at_booking' => 'when you book', 'at_pickup' => 'at pickup', default => null };
@endphp
<div class="bg-ink-50">
<script>
    window.stripePayment = (key, amounts, plan) => ({
        plan, stripe: null, elements: null, ready: false, busy: false, confirming: false, error: null, loadError: null,
        init() {
            const start = () => {
                if (! window.Stripe) { this.loadError = 'The secure payment form could not load. Check your connection and refresh.'; return; }
                this.stripe = window.Stripe(key);
                this.elements = this.stripe.elements({
                    mode: 'payment', currency: 'usd', amount: amounts[this.plan] ?? Object.values(amounts)[0],
                    setupFutureUsage: 'off_session', paymentMethodTypes: ['card'],
                    appearance: { theme: 'stripe', variables: { colorPrimary: '#007c8f', colorText: '#071c3d', borderRadius: '12px', fontFamily: 'Inter, system-ui, sans-serif' } },
                    fonts: [{ cssSrc: 'https://fonts.bunny.net/css?family=inter:400,500,600' }],
                });
                const element = this.elements.create('payment', { layout: 'tabs', wallets: { link: 'never' }, fields: { billingDetails: { address: { country: 'auto' } } } });
                element.on('ready', () => { this.ready = true; });
                element.mount(this.$refs.element);
            };
            if (window.Stripe) { start(); } else {
                const s = document.createElement('script');
                s.src = 'https://js.stripe.com/v3/';
                s.onload = start; s.onerror = () => { this.loadError = 'The secure payment form could not load. Check your connection and refresh.'; };
                document.head.appendChild(s);
            }
            this.$watch('plan', v => { if (this.elements && amounts[v]) this.elements.update({ amount: amounts[v] }); });
        },
        async submit() {
            if (! this.ready || this.busy) return;
            this.error = null; this.busy = true; this.confirming = false;
            const { error } = await this.elements.submit();
            if (error) { this.error = error.message; this.busy = false; return; }
            await this.$wire.pay();
            if (! this.confirming) this.busy = false;
        },
        async confirm({ clientSecret, returnUrl }) {
            this.confirming = true;
            const { error, paymentIntent } = await this.stripe.confirmPayment({
                elements: this.elements, clientSecret, redirect: 'if_required', confirmParams: { return_url: returnUrl },
            });
            if (error) { this.error = error.message; this.busy = false; this.confirming = false; return; }
            window.location.href = returnUrl + (returnUrl.includes('?') ? '&' : '?') + 'payment_intent=' + encodeURIComponent(paymentIntent.id);
        },
    });
</script>
    <div class="site-container grid gap-8 py-8 lg:grid-cols-[1fr_400px] lg:py-10"
         x-data="stripePayment(@js($publishableKey), @js($amounts), $wire.entangle('plan').live)"
         @stripe-confirm.window="confirm($event.detail)">
        <div>
            <a href="{{ route('book.review', $hold) }}" class="inline-flex items-center gap-1 t-label text-teal-700 hover:underline"><x-site.icon name="chevron-left" class="size-4" />Back to review</a>
            <p class="mt-5 t-eyebrow text-teal-600">Step 5 of 6</p>
            <h1 class="mt-2 t-display">Secure payment</h1>
            <p class="mt-2 t-body-lg text-ink-500">Choose how to pay. Your rental charges and your security deposit are handled separately.</p>

            @if (! $chargeable || $plans === [] || ! $publishableKey)
                <div class="mt-6 rounded-2xl border border-sand-400 bg-sand-100 p-5" role="status" data-test="payment-unavailable">
                    <p class="t-h4">Online payment isn’t available for this trip yet</p>
                    <p class="mt-1 t-small text-navy-900">
                        @if (! $chargeable) Some prices are still being confirmed ({{ implode(' ', $this->quote->missing()) }}).
                        @elseif ($plans === []) Coastal Ride hasn’t set up online payment options yet.
                        @else Our payment provider isn’t connected yet. @endif
                        To book now, call or text <a class="font-semibold text-teal-700" href="tel:{{ config('site.phone_e164') }}">{{ config('site.phone') }}</a>.
                    </p>
                </div>
            @else
            {{-- How would you like to pay? --}}
            <section class="mt-6 rounded-[20px] border border-ink-200 bg-white p-5 sm:p-6" aria-labelledby="plan-title">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="plan-title" class="t-h3">How would you like to pay?</h2>
                    <x-site.policy-label :status="$plansStatus" />
                </div>
                <p class="mt-1 t-small text-ink-500">Only the options Coastal Ride offers online are shown.</p>
                <div class="mt-4 space-y-3" role="radiogroup" aria-labelledby="plan-title">
                    @foreach ($plans as $p)
                        @php
                            [$title, $text] = $p === PaymentPlan::Full
                                ? ['Pay in full now', 'Pay the full rental total today. Nothing more is due at pickup except the deposit.']
                                : ['Pay a reservation deposit', 'Pay '.$money($amounts['part']).' now ('.$partPercent.'%) to confirm. The balance of '.$money($total - $amounts['part']).' is due before pickup.'];
                        @endphp
                        <label @class(['flex cursor-pointer items-center gap-4 rounded-2xl border p-4 transition', 'border-teal-600 bg-aqua-100/60 ring-1 ring-teal-600' => $plan === $p->value, 'border-ink-200 hover:border-teal-600' => $plan !== $p->value])>
                            <span @class(['grid size-11 shrink-0 place-items-center rounded-xl', 'bg-teal-600 text-white' => $plan === $p->value, 'bg-aqua-100 text-teal-600' => $plan !== $p->value])>
                                <x-site.icon :name="$p === PaymentPlan::Full ? 'card' : 'dollar'" class="size-5" />
                            </span>
                            <span class="flex-1"><span class="block t-h4">{{ $title }}</span><span class="block t-small text-ink-500">{{ $text }}</span></span>
                            <input type="radio" wire:model.live="plan" value="{{ $p->value }}" class="size-5 accent-teal-600" data-test="plan-{{ $p->value }}">
                        </label>
                    @endforeach
                </div>
                @error('plan')<p class="mt-2 field-error">{{ $message }}</p>@enderror
            </section>

            {{-- Security deposit (placed in phase 9; shown here so the customer knows before paying) --}}
            <section class="mt-6 rounded-[20px] border border-ink-200 bg-white p-5 sm:p-6" aria-labelledby="deposit-title">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="deposit-title" class="t-h3">Security deposit</h2>
                    <x-site.policy-label :status="$depositStatus" />
                </div>
                <p class="mt-1 t-small text-ink-500">Refundable. Separate from your rental charges. The method depends on your rental length.</p>
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    <div class="rounded-2xl border border-teal-600 bg-aqua-100/60 p-4">
                        <p class="flex items-center gap-2 t-label"><x-site.icon name="clock" class="size-4 text-teal-600" />Temporary card hold</p>
                        <p class="mt-2 t-small text-navy-900">An authorization placed on your card{{ $holdWhen ? ' '.$holdWhen : '' }}. It is not a charge and is released after return. Card holds expire after a limited number of days, so they’re used only when your rental fits that window.</p>
                    </div>
                    <div class="rounded-2xl border border-ink-200 bg-ink-50 p-4">
                        <p class="flex items-center gap-2 t-label"><x-site.icon name="dollar" class="size-4 text-teal-600" />Refundable deposit charge</p>
                        <p class="mt-2 t-small text-ink-500">For longer rentals the deposit is charged, then refunded to the same card after return, less any documented charges allowed by your agreement.</p>
                    </div>
                </div>
                <p class="mt-4 flex items-center justify-between rounded-xl bg-sand-100 px-4 py-3 t-label">
                    <span>Deposit hold{{ $holdWhen ? ' '.$holdWhen : '' }}</span><span class="font-display text-[18px] font-extrabold" data-test="deposit-amount">{{ $depositText }}</span>
                </p>
                <p class="mt-3 t-caption text-ink-500">Debit cards: a hold sets aside real money in your account until it is released. Deposit amounts and timing are set by Coastal Ride policy and Stripe’s authorization limits for your card.</p>
            </section>

            {{-- Payment details --}}
            <section class="mt-6 rounded-[20px] border border-ink-200 bg-white p-5 sm:p-6" aria-labelledby="pay-title">
                <h2 id="pay-title" class="t-h3">Payment details</h2>
                <div class="mt-4 rounded-2xl border border-dashed border-teal-600/50 p-4">
                    <p class="mb-3 flex items-center gap-1.5 t-caption text-teal-700"><x-site.icon name="lock" class="size-3.5" />Secure card fields by Stripe</p>
                    <div wire:ignore x-ref="element" class="min-h-[120px]" data-test="payment-element"></div>
                    <p x-show="!ready && !loadError" class="t-small text-ink-500">Loading secure payment form…</p>
                    <p x-show="loadError" x-cloak class="field-error" x-text="loadError"></p>
                </div>
                <p class="mt-3 flex items-start gap-2 t-caption text-ink-500"><x-site.icon name="shield" class="mt-px size-4 text-success-700" />Card details go directly to Stripe. Coastal Ride never sees or stores your full card number or security code.</p>

                <div class="mt-5 space-y-3">
                    <label class="flex items-start gap-3 t-small text-navy-900">
                        <input type="checkbox" wire:model="authorize" class="mt-0.5 size-5 shrink-0 accent-teal-600" data-test="authorize">
                        <span>I authorize Coastal Ride to charge <strong>{{ $money($due) }}</strong> now{!! $deposit !== null ? ' and to place a refundable security deposit hold of <strong>'.e($money($deposit)).'</strong> on this card'.e($holdWhen ? ' '.$holdWhen : '') : '' !!}.</span>
                    </label>
                    @error('authorize')<p class="field-error">{{ $message }}</p>@enderror
                    <label class="flex items-start gap-3 t-small text-navy-900">
                        <input type="checkbox" wire:model="saveCard" class="mt-0.5 size-5 shrink-0 accent-teal-600" data-test="save-card">
                        <span>Save this card securely with Stripe for the deposit and for charges permitted by my rental agreement. Any later charge is documented and shared with me first.</span>
                    </label>
                    @error('saveCard')<p class="field-error">{{ $message }}</p>@enderror
                    <label class="flex items-start gap-3 t-small text-navy-900">
                        <input type="checkbox" wire:model="smsOptIn" class="mt-0.5 size-5 shrink-0 accent-teal-600">
                        <span>Text me booking updates (optional). Msg &amp; data rates may apply. Reply STOP to opt out.</span>
                    </label>
                </div>
            </section>
            @endif
        </div>

        <div>
            <x-site.booking-summary :hold="$hold" :quote="$this->quote" :due-now="$due" :held-until="$heldUntil" :edit-vehicle="false">
                <div class="mt-4" aria-live="polite">
                    @if ($problem)
                        <p class="mb-3 rounded-xl bg-danger-100 p-3 t-small text-danger-700" role="alert" data-test="payment-problem">{{ $problem }}</p>
                    @endif
                    <p x-show="error" x-cloak class="mb-3 rounded-xl bg-danger-100 p-3 t-small text-danger-700" role="alert" x-text="error" data-test="card-error"></p>
                    <p x-show="busy" x-cloak class="mb-3 flex items-center gap-2 rounded-xl bg-aqua-100 p-3 t-small text-teal-700" role="status"><x-site.icon name="clock" class="size-4" />Processing your payment. Don’t close this page.</p>
                    @if ($chargeable && $plans !== [] && $publishableKey)
                        <button type="button" class="btn-primary w-full" @click="submit()" :disabled="!ready || busy" data-test="pay">
                            <x-site.icon name="lock" class="size-[18px]" />Pay {{ $money($due) }} securely
                        </button>
                    @endif
                </div>
            </x-site.booking-summary>
            <p class="mt-4 flex items-start gap-2 rounded-2xl border border-ink-200 bg-white p-4 t-caption text-navy-900"><x-site.icon name="lock" class="size-4 text-teal-600" />Payments processed by Stripe. Your reservation is confirmed only after payment succeeds.</p>
        </div>
    </div>
</div>
