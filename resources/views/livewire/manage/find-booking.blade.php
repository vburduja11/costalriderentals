{{-- Figma MB-01 "Find my booking — Desktop" (115:2131) --}}
<div id="main" class="bg-ink-50">
    <div class="site-container flex justify-center py-12 lg:py-20">
        <div class="w-full max-w-[520px]">
            @if (session('manage.notice'))
                <p class="mb-4 flex items-start gap-2 rounded-2xl border border-warning-100 bg-warning-100 p-4 t-small text-navy-900" role="status"><x-site.icon name="info" class="mt-0.5 size-4 shrink-0 text-warning-700" />{{ session('manage.notice') }}</p>
            @endif

            @if ($sentTo === null)
                <form wire:submit="sendCode" class="card p-6 sm:p-9" novalidate>
                    <p class="t-eyebrow text-teal-600">Manage booking</p>
                    <h1 class="mt-4 t-display">Find your reservation</h1>
                    <p class="mt-4 t-body text-ink-500">We’ll email a one-time code to the address on the booking. No password needed.</p>

                    <label class="mt-6 block">
                        <span class="field-label">Reservation number</span>
                        <input type="text" wire:model="number" class="field @error('number') border-danger-700 @enderror" placeholder="CR-XXXXX" autocomplete="off" autocapitalize="characters" data-test="number">
                        @error('number')<span class="field-error" role="alert">{{ $message }}</span>@enderror
                    </label>
                    <label class="mt-4 block">
                        <span class="field-label">Email or mobile on the booking</span>
                        <input type="text" wire:model="contact" class="field @error('contact') border-danger-700 @enderror" placeholder="jordan@example.com" autocomplete="email" data-test="contact">
                        @error('contact')<span class="field-error" role="alert">{{ $message }}</span>@enderror
                    </label>
                    <button type="submit" class="btn-primary mt-6 w-full" data-test="send-code" wire:loading.attr="disabled">Send my code</button>
                    <p class="mt-4 flex items-start gap-2 t-caption text-navy-900"><x-site.icon name="lock" class="mt-px size-4 shrink-0 text-success-700" />Codes expire in 10 minutes. Booking links in emails are signed and time-limited.</p>
                </form>
            @else
                <form wire:submit="verify" class="card p-6 sm:p-9" novalidate
                      x-data="{ digits: ['', '', '', '', '', ''], wait: @js($wait),
                                sync() { $wire.code = this.digits.join(''); },
                                put(i, e) { const v = e.target.value.replace(/\D/g, ''); if (v.length > 1) { v.slice(0, 6).split('').forEach((d, j) => this.digits[j] = d); this.sync(); this.$refs['d' + Math.min(5, v.length - 1)].focus(); return; } this.digits[i] = v; this.sync(); if (v && i < 5) this.$refs['d' + (i + 1)].focus(); },
                                back(i, e) { if (! this.digits[i] && i > 0) this.$refs['d' + (i - 1)].focus(); } }"
                      x-init="setInterval(() => { if (wait > 0) wait-- }, 1000); $nextTick(() => $refs.d0.focus())"
                      x-on:code-reset.window="digits = ['', '', '', '', '', '']">
                    <p class="t-eyebrow text-teal-600">Code sent</p>
                    <h1 class="mt-4 t-h3">Enter the 6-digit code</h1>
                    <p class="mt-3 t-small text-ink-500">Sent to {{ $sentTo }}</p>
                    <div class="mt-5 flex gap-2.5 sm:gap-3" role="group" aria-label="6-digit code">
                        @foreach (range(0, 5) as $i)
                            <input type="text" inputmode="numeric" maxlength="6" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" aria-label="Digit {{ $i + 1 }}"
                                   x-ref="d{{ $i }}" x-model="digits[{{ $i }}]" x-on:input="put({{ $i }}, $event)" x-on:keydown.backspace="back({{ $i }}, $event)"
                                   class="h-[60px] w-full min-w-0 rounded-[10px] border border-ink-300 bg-white text-center font-display text-[24px] font-bold text-navy-900 focus:border-teal-600 focus:ring-2 focus:ring-teal-600/25 focus:outline-none" data-test="digit-{{ $i }}">
                        @endforeach
                    </div>
                    @error('code')<p class="field-error" role="alert">{{ $message }}</p>@enderror
                    <button type="submit" class="btn-primary mt-5 w-full" data-test="verify" wire:loading.attr="disabled">Verify</button>
                    <p class="mt-4 t-small text-ink-500">
                        <span x-show="wait > 0">Resend code in <span x-text="Math.floor(wait / 60) + ':' + String(wait % 60).padStart(2, '0')"></span></span>
                        <button type="button" x-show="wait <= 0" x-cloak wire:click="resend" x-on:click="wait = 60" class="btn-link text-[14px]">Send a new code</button>
                        · <button type="button" wire:click="startOver" class="btn-link text-[14px]">Use another booking</button>
                    </p>
                    <p class="mt-4 flex items-start gap-2 t-caption text-navy-900"><x-site.icon name="mail" class="mt-px size-4 shrink-0 text-teal-600" />The email also has a link that opens your booking straight away.</p>
                </form>
            @endif
        </div>
    </div>
</div>
