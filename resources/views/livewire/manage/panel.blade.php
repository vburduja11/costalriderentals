@php
    use App\Support\Money;
    $titles = ['dates' => 'Change your dates', 'extend' => 'Extend your rental', 'extras' => 'Add equipment', 'driver' => 'Add a driver',
        'license' => 'Upload a new license photo', 'cancel' => 'Cancel your booking', 'pay' => 'Pay your balance', 'deposit-card' => 'Card for the security deposit'];
    $isHold = $panel === 'deposit-card';
    $diff = $preview?->differenceCents();
@endphp
<div class="fixed inset-0 z-50 flex items-end justify-center bg-navy-900/50 sm:items-center sm:p-6" role="dialog" aria-modal="true" aria-labelledby="panel-title"
     x-data x-on:keydown.escape.window="$wire.close()" wire:key="panel-{{ $panel }}">
    <div class="max-h-[92dvh] w-full overflow-y-auto rounded-t-[28px] bg-white p-5 shadow-card-hover sm:max-w-[600px] sm:rounded-[28px] sm:p-8" data-test="panel">
        <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-ink-300 sm:hidden"></div>
        <div class="flex items-start justify-between gap-4">
            <h2 id="panel-title" class="t-h2">{{ $isHold ? $titles[$panel] : ($clientSecret ? 'Pay '.Money::format($payCents) : $titles[$panel]) }}</h2>
            <button type="button" wire:click="close" class="grid size-10 place-items-center rounded-full hover:bg-ink-50" aria-label="Close"><x-site.icon name="x" class="size-5" /></button>
        </div>

        @if ($clientSecret)
            {{-- Stripe Payment Element (spec I6): card details go straight to Stripe. --}}
            <div class="mt-5" x-data="managePayment(@js($publishableKey), @js($clientSecret), @js(route('manage.paid', ['reservation' => $r->public_id])))">
                <p class="t-small text-ink-500">{{ $payLabel }} · {{ $r->number }}</p>
                <div class="mt-4 min-h-[120px]" x-ref="element" wire:ignore></div>
                <p x-show="error" x-text="error" class="field-error" role="alert"></p>
                @if ($isHold)
                    <p class="mt-3 t-small text-ink-600">This is a hold, not a charge. {{ Money::format($payCents) }} is blocked on this card while you have the car and released after it comes back, unless charges are owed. The card must be in your name or a listed driver’s name.</p>
                @endif
                <button type="button" class="btn-primary mt-5 w-full" x-on:click="pay()" x-bind:disabled="! ready || busy" data-test="pay-now">{{ $isHold ? 'Hold '.Money::format($payCents) : 'Pay '.Money::format($payCents) }}</button>
                @unless ($isHold)<p class="mt-3 t-caption text-ink-500">Your card is saved securely with Stripe for the security deposit and for charges permitted by your rental agreement. Any later charge is documented and shared with you first.</p>@endunless
                <p class="mt-3 flex items-start gap-2 t-caption text-ink-500"><x-site.icon name="lock" class="size-4 text-teal-600" />{{ $isHold ? 'Card details go straight to Stripe. We never see the full number.' : 'Your booking changes only after the payment succeeds.' }}</p>
            </div>
        @elseif (in_array($panel, ['dates', 'extend'], true))
            <div class="mt-5 grid gap-3 sm:grid-cols-2">
                @if ($panel === 'dates')
                    <label class="block"><span class="field-label">New pickup</span><input type="datetime-local" step="900" wire:model.live.debounce.400ms="newPickup" class="field" data-test="new-pickup"></label>
                @else
                    <p class="t-small text-ink-500 sm:col-span-2">Current return: {{ $r->return_at->format('D, M j · g:i A') }}</p>
                    <div class="flex flex-wrap gap-2 sm:col-span-2">
                        @foreach ([1 => '+1 day', 2 => '+2 days', 7 => '+1 week'] as $d => $label)
                            <button type="button" wire:click="extendBy({{ $d }})" class="chip" data-test="extend-{{ $d }}" aria-pressed="{{ $newReturn === $r->return_at->copy()->addDays($d)->format('Y-m-d\TH:i') ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                @endif
                <label class="block {{ $panel === 'extend' ? 'sm:col-span-2' : '' }}"><span class="field-label">New return</span><input type="datetime-local" step="900" wire:model.live.debounce.400ms="newReturn" class="field" data-test="new-return"></label>
            </div>
            @include('livewire.manage.preview')
        @elseif ($panel === 'extras')
            <ul class="mt-5 divide-y divide-ink-200">
                @foreach ($addons as $addon)
                    <li class="flex items-center gap-3 py-3">
                        <div class="flex-1"><p class="t-label">{{ $addon->name }}</p><p class="t-caption text-ink-500">{{ $addon->price_cents !== null ? Money::format($addon->price_cents).' '.($addon->pricing_model->value === 'per_day' ? 'per day' : 'per rental') : 'Price to be confirmed' }}</p></div>
                        <select wire:model.live="addonQty.{{ $addon->id }}" class="field h-10 w-20" aria-label="How many {{ $addon->name }}" data-test="addon-{{ $addon->slug }}">
                            @foreach (range(0, max(1, (int) ($addon->max_per_reservation ?? 4))) as $q)<option value="{{ $q }}">{{ $q }}</option>@endforeach
                        </select>
                    </li>
                @endforeach
            </ul>
            @include('livewire.manage.preview')
        @elseif ($panel === 'driver')
            <div class="mt-5 grid gap-3 sm:grid-cols-2">
                <label class="block sm:col-span-2"><span class="field-label">Full name (as on the license)</span><input type="text" wire:model="driver.full_name" class="field" data-test="driver-name">@error('driver.full_name')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="field-label">Date of birth</span><input type="date" wire:model="driver.dob" class="field" data-test="driver-dob">@error('driver.dob')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="field-label">Email (optional)</span><input type="email" wire:model="driver.email" class="field">@error('driver.email')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="field-label">License issuing state</span><select wire:model="driver.license_region" class="field" data-test="driver-license_region">@foreach (\App\Support\UsStates::values() as $state)<option value="{{ $state }}">{{ $state }}</option>@endforeach</select>@error('driver.license_region')<span class="field-error">{{ $message }}</span>@enderror</label>
                <label class="block"><span class="field-label">License expires</span><input type="date" wire:model="driver.license_expires" class="field" data-test="driver-expires">@error('driver.license_expires')<span class="field-error">{{ $message }}</span>@enderror</label>
                @foreach (['front' => 'Front of license', 'back' => 'Back of license'] as $side => $label)
                    <label class="block"><span class="field-label">{{ $label }}</span><input type="file" accept="image/jpeg,image/png,image/webp" wire:model="{{ $side }}" class="block w-full t-small" data-test="driver-{{ $side }}">@error($side)<span class="field-error">{{ $message }}</span>@enderror</label>
                @endforeach
            </div>
            <p class="mt-3 flex items-start gap-2 t-caption text-ink-500"><x-site.icon name="lock" class="size-4 text-teal-600" />Photos are stored encrypted and only our staff can see them. Our team checks every license before pickup.</p>
            @include('livewire.manage.preview')
        @elseif ($panel === 'license')
            <p class="mt-3 t-small text-ink-500">Take the photo in good light, with all four corners showing and no glare.</p>
            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach (['front' => 'Front of license', 'back' => 'Back of license'] as $side => $label)
                    <label class="block"><span class="field-label">{{ $label }}</span><input type="file" accept="image/jpeg,image/png,image/webp" wire:model="{{ $side }}" class="block w-full t-small" data-test="license-{{ $side }}">@error($side)<span class="field-error">{{ $message }}</span>@enderror</label>
                @endforeach
            </div>
            @error('change')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            <button type="button" wire:click="uploadLicense" class="btn-primary mt-5 w-full" data-test="send-photo">Send photo</button>
        @elseif ($panel === 'cancel')
            <div class="mt-5 rounded-2xl border border-ink-200 p-4">
                @if ($cancelRefund !== null)
                    <p class="t-label" data-test="cancel-refund">You’ll get {{ Money::format($cancelRefund) }} back</p>
                    <p class="mt-1 t-caption text-ink-500">To the card you paid with, under our cancellation terms. Banks usually show it in 5–10 business days.</p>
                @else
                    <p class="flex flex-wrap items-center gap-2 t-label" data-test="cancel-refund">Refund confirmed by our team <x-site.policy-label :status="\App\Domain\Settings\SettingStatus::NeedsClientApproval" /></p>
                    <p class="mt-1 t-caption text-ink-500">Our cancellation terms are being finalized. We’ll email you the refund amount after you cancel.</p>
                @endif
            </div>
            <label class="mt-4 block"><span class="field-label">Reason (optional)</span><input type="text" wire:model="cancelReason" class="field" placeholder="Plans changed"></label>
            @error('change')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            <div class="mt-5 grid gap-3 sm:grid-cols-2">
                <button type="button" wire:click="cancelBooking" class="btn h-[52px] bg-danger-700 text-white hover:bg-danger-700/90" data-test="confirm-cancel">Cancel booking</button>
                <button type="button" wire:click="close" class="btn-outline">Keep my booking</button>
            </div>
        @elseif ($panel === 'pay')
            @error('change')<p class="mt-4 field-error" role="alert">{{ $message }}</p>@enderror
        @endif
    </div>
</div>

@script
<script>
    window.managePayment = window.managePayment || ((key, clientSecret, returnUrl) => ({
        stripe: null, elements: null, ready: false, busy: false, error: null,
        init() {
            const start = () => {
                if (! window.Stripe) { this.error = 'The secure payment form could not load. Check your connection and refresh.'; return; }
                this.stripe = window.Stripe(key);
                this.elements = this.stripe.elements({ clientSecret, appearance: { theme: 'stripe', variables: { colorPrimary: '#007c8f', colorText: '#071c3d', borderRadius: '12px', fontFamily: 'Inter, system-ui, sans-serif' } } });
                const el = this.elements.create('payment', { layout: 'tabs' });
                el.on('ready', () => this.ready = true);
                el.mount(this.$refs.element);
            };
            if (window.Stripe) { start(); return; }
            const s = document.createElement('script'); s.src = 'https://js.stripe.com/v3/'; s.onload = start;
            s.onerror = () => this.error = 'The secure payment form could not load. Check your connection and refresh.';
            document.head.appendChild(s);
        },
        async pay() {
            this.busy = true; this.error = null;
            const { error, paymentIntent } = await this.stripe.confirmPayment({ elements: this.elements, redirect: 'if_required', confirmParams: { return_url: returnUrl } });
            if (error) { this.error = error.message; this.busy = false; return; }
            window.location = returnUrl + '?payment_intent=' + encodeURIComponent(paymentIntent.id);
        },
    }));
</script>
@endscript
