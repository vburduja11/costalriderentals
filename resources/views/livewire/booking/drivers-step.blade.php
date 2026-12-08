@php
    $policy = app(\App\Domain\Settings\Policy::class);
    $fee = $policy->value('drivers.additional_driver_fee');
    $feePer = $policy->value('drivers.additional_driver_fee_per') === 'trip' ? 'per driver per trip' : 'per driver per day';
    $feeStatus = $policy->ruleStatus(3);
    $minAge = $this->minAge();
    $max = $this->maxDrivers();
@endphp
<div class="bg-ink-50">
    <div class="site-container grid gap-8 py-8 lg:grid-cols-[1fr_400px] lg:py-10">
        <form wire:submit="save" novalidate>
            <a href="{{ route('book.extras', $hold) }}" class="inline-flex items-center gap-1 t-label text-teal-700 hover:underline"><x-site.icon name="chevron-left" class="size-4" />Back to extras</a>
            <p class="mt-5 t-eyebrow text-teal-600">Step 3 of 6</p>
            <h1 class="mt-2 t-display">Who’s driving?</h1>
            <p class="mt-2 t-body-lg text-ink-500">Enter details exactly as they appear on the driver’s license. We verify every driver before pickup.</p>

            @if ($errors->any())
                <div class="mt-6 rounded-2xl border border-danger-700/30 bg-danger-100 p-4 t-small" role="alert" data-test="form-errors">
                    <p class="font-semibold text-danger-700">Please check the highlighted fields.</p>
                </div>
            @endif

            {{-- Primary renter --}}
            <section class="mt-6 rounded-[20px] border border-ink-200 bg-white p-5 sm:p-6" aria-labelledby="renter-title">
                <div class="flex gap-3">
                    <span class="grid size-10 place-items-center rounded-xl bg-aqua-100 text-teal-600"><x-site.icon name="user" /></span>
                    <div><h2 id="renter-title" class="t-h3 text-[20px]">Primary renter</h2><p class="t-small text-ink-500">The person who signs the agreement and pays.</p></div>
                </div>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    @foreach ([
                        ['renter.full_name', 'Full legal name', 'text', 'name', null, 'sm:col-span-1'],
                        ['renter.dob', 'Date of birth', 'date', 'bday', 'Must match your license', ''],
                        ['renter.email', 'Email address', 'email', 'email', null, ''],
                        ['renter.phone', 'Mobile phone', 'tel', 'tel', 'For pickup updates and booking codes', ''],
                        ['renter.address_line1', 'Residential address', 'text', 'street-address', null, 'sm:col-span-2'],
                    ] as [$model, $label, $type, $auto, $hint, $span])
                        <div class="{{ $span }}">
                            <label for="{{ $model }}" class="field-label">{{ $label }}</label>
                            <input id="{{ $model }}" wire:model="{{ $model }}" type="{{ $type }}" autocomplete="{{ $auto }}" @if($type === 'date' && $model === 'renter.dob') max="{{ now()->toDateString() }}" @endif
                                   @class(['field', 'border-danger-700!' => $errors->has($model)]) @error($model) aria-invalid="true" aria-describedby="{{ $model }}-error" @enderror data-test="{{ str_replace('.', '-', $model) }}">
                            @error($model)<p id="{{ $model }}-error" class="field-error">{{ $message }}</p>@else @if($hint)<p class="field-hint">{{ $hint }}</p>@endif @enderror
                        </div>
                    @endforeach
                    <div class="grid gap-4 sm:col-span-2 sm:grid-cols-3">
                        @foreach ([['renter.city', 'City', 'address-level2'], ['renter.region', 'State / region', 'address-level1'], ['renter.zip', 'ZIP / postal code', 'postal-code']] as [$model, $label, $auto])
                            <div>
                                <label for="{{ $model }}" class="field-label">{{ $label }}</label>
                                <input id="{{ $model }}" wire:model="{{ $model }}" type="text" autocomplete="{{ $auto }}" @class(['field', 'border-danger-700!' => $errors->has($model)]) data-test="{{ str_replace('.', '-', $model) }}">
                                @error($model)<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                    <div>
                        <label for="renter.license_region" class="field-label">License issuing state</label>
                        <select id="renter.license_region" wire:model.live="renter.license_region" @class(['field', 'border-danger-700!' => $errors->has('renter.license_region')]) data-test="renter-license_region">
                            <option value="">Choose a state</option>
                            @foreach (\App\Support\UsStates::values() as $state)<option value="{{ $state }}">{{ $state }}</option>@endforeach
                        </select>
                        @error('renter.license_region')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="renter.license_expires" class="field-label">License expiration date</label>
                        <input id="renter.license_expires" wire:model="renter.license_expires" type="date" @class(['field', 'border-danger-700!' => $errors->has('renter.license_expires')]) data-test="renter-license_expires">
                        @error('renter.license_expires')<p class="field-error">{{ $message }}</p>@else<p class="field-hint">Must be valid through your return date</p>@enderror
                    </div>
                </div>
                {{-- Required: the renter's own insurance is primary in Florida (agreement, Florida note). --}}
                <h3 class="mt-6 t-label">Your car insurance</h3>
                <p class="t-small text-ink-500">Your own auto insurance comes first in Florida. Copy it from your insurance card.</p>
                <div class="mt-3 grid gap-4 sm:grid-cols-3">
                    @foreach ([['insurance_company', 'Insurance provider', 'text', 'e.g. Geico'], ['insurance_policy', 'Policy number', 'text', ''], ['insurance_expires', 'Policy expiration date', 'date', '']] as [$key, $label, $type, $ph])
                        @php $model = "renter.{$key}"; @endphp
                        <div>
                            <label for="{{ $model }}" class="field-label">{{ $label }}</label>
                            <input id="{{ $model }}" wire:model.blur="{{ $model }}" type="{{ $type }}" @if ($ph) placeholder="{{ $ph }}" @endif autocomplete="off" @class(['field', 'border-danger-700!' => $errors->has($model)]) data-test="renter-{{ $key }}">
                            @error($model)<p class="field-error">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- License photos --}}
            <section class="mt-5 rounded-[20px] border border-ink-200 bg-white p-5 sm:p-6" aria-labelledby="photos-title">
                <div class="flex flex-wrap items-start gap-3">
                    <span class="grid size-10 place-items-center rounded-xl bg-aqua-100 text-teal-600"><x-site.icon name="id-card" /></span>
                    <div class="flex-1"><h2 id="photos-title" class="t-h3 text-[20px]">Driver’s license photos</h2><p class="t-small text-ink-500">Front is always required. Back is required for licenses issued outside Florida.</p></div>
                    @if (isset($uploaded['renter']['front']))
                        <span class="pill bg-aqua-100 text-teal-700"><span class="size-1.5 rounded-full bg-teal-600"></span>Uploaded · staff will verify</span>
                    @else
                        <span class="pill bg-sand-100 text-warning-700"><span class="size-1.5 rounded-full bg-warning-700"></span>Verification pending</span>
                    @endif
                </div>
                <div class="mt-4">
                    <x-site.license-upload who="renter" :uploaded="$uploaded['renter'] ?? []" :needs-back="\App\Livewire\Booking\DriversStep::needsBack($renter['license_region'])" />
                </div>
                <p class="mt-3 flex items-center gap-2 t-caption text-ink-500"><x-site.icon name="info" class="size-4 text-teal-600" />Lay the card flat in good light so all four corners and the text are sharp. No glare.</p>
            </section>

            {{-- Protection + consent --}}
            <section class="mt-5 rounded-[20px] border border-ink-200 bg-white p-5 sm:p-6" aria-labelledby="protected-title">
                <div class="flex gap-3"><span class="grid size-10 place-items-center rounded-xl bg-aqua-100 text-teal-600"><x-site.icon name="lock" /></span><h2 id="protected-title" class="self-center t-h3 text-[20px]">Your license is protected</h2></div>
                <ul class="mt-4 list-disc space-y-1.5 rounded-xl bg-ink-50 py-4 pr-4 pl-8 t-small text-navy-900">
                    <li>Images upload over an encrypted connection to private storage — never to a public folder.</li>
                    <li>Only authorized Coastal Ride staff can view them, and every view is logged.</li>
                    <li>We use them only to verify eligibility for this rental, never for marketing.</li>
                    <li>Images are deleted after the retention period set in our privacy policy.</li>
                </ul>
                <label class="mt-4 flex gap-3 t-small">
                    <input type="checkbox" wire:model="consent" class="mt-0.5 size-5 shrink-0 rounded accent-teal-600" data-test="consent">
                    <span>I consent to Coastal Ride collecting and securely storing images of my driver’s license to verify my eligibility.</span>
                </label>
                @error('consent')<p class="field-error ml-8">{{ $message }}</p>@enderror
                <label class="mt-3 flex gap-3 t-small">
                    <input type="checkbox" wire:model="ageConfirmed" class="mt-0.5 size-5 shrink-0 rounded accent-teal-600" data-test="age-confirmed">
                    <span>I confirm every driver is {{ $minAge ? "at least {$minAge} years old" : 'old enough under the rental rules' }} and holds a valid, unrestricted driver’s license.</span>
                </label>
                @error('ageConfirmed')<p class="field-error ml-8">{{ $message }}</p>@enderror
                @if ($requirement && ! $requirement['status']->isApproved())
                    <p class="mt-3 flex flex-wrap items-center gap-2 t-caption text-ink-500"><x-site.policy-label :status="$requirement['status']" label="Policy to confirm" />Minimum age and young-driver rules must be confirmed by Coastal Ride.</p>
                @endif
            </section>

            {{-- Additional drivers --}}
            <section class="mt-5 rounded-[20px] border border-ink-200 bg-white p-5 sm:p-6" aria-labelledby="drivers-title">
                <div class="flex gap-3">
                    <span class="grid size-10 place-items-center rounded-xl bg-aqua-100 text-teal-600"><x-site.icon name="user-plus" /></span>
                    <div><h2 id="drivers-title" class="t-h3 text-[20px]">Additional drivers</h2><p class="t-small text-ink-500">Only approved drivers are listed on the rental agreement and allowed to drive.</p></div>
                </div>
                <div class="mt-4 space-y-4">
                    @foreach ($drivers as $i => $d)
                        <fieldset class="rounded-2xl border border-ink-200 p-4" wire:key="driver-{{ $d['key'] }}">
                            <legend class="px-1 t-label">Driver {{ $i + 2 }}</legend>
                            <div class="grid gap-3 sm:grid-cols-2">
                                @foreach ([['full_name', 'Full legal name', 'text'], ['dob', 'Date of birth', 'date'], ['email', 'Email (optional)', 'email'], ['license_region', 'License issuing state', 'select'], ['license_expires', 'License expiration date', 'date']] as [$key, $label, $type])
                                    @php $model = "drivers.{$i}.{$key}"; @endphp
                                    <div>
                                        <label for="{{ $model }}" class="field-label">{{ $label }}</label>
                                        @if ($type === 'select')
                                            <select id="{{ $model }}" wire:model.live="{{ $model }}" @class(['field', 'border-danger-700!' => $errors->has($model)]) data-test="{{ str_replace('.', '-', $model) }}">
                                                <option value="">Choose a state</option>
                                                @foreach (\App\Support\UsStates::values() as $state)<option value="{{ $state }}">{{ $state }}</option>@endforeach
                                            </select>
                                        @else
                                            <input id="{{ $model }}" wire:model="{{ $model }}" type="{{ $type }}" @class(['field', 'border-danger-700!' => $errors->has($model)]) data-test="{{ str_replace('.', '-', $model) }}">
                                        @endif
                                        @error($model)<p class="field-error">{{ $message }}</p>@enderror
                                    </div>
                                @endforeach
                                <div class="flex items-end justify-end">
                                    <button type="button" wire:click="removeDriver({{ $i }})" class="t-label text-danger-700 hover:underline">Remove driver</button>
                                </div>
                            </div>
                            <p class="mt-4 mb-2 t-label">License photos</p>
                            <x-site.license-upload :who="$d['key']" :uploaded="$uploaded[$d['key']] ?? []" :needs-back="\App\Livewire\Booking\DriversStep::needsBack($d['license_region'])" />
                        </fieldset>
                    @endforeach
                </div>
                @error('drivers')<p class="field-error">{{ $message }}</p>@enderror
                @if ($max === null || count($drivers) < $max)
                    <button type="button" wire:click="addDriver" class="btn-outline mt-4" data-test="add-driver"><x-site.icon name="user-plus" />Add another driver</button>
                @endif
                <p class="mt-3 flex flex-wrap items-center gap-2 t-caption text-ink-500">
                    Additional driver fee: {{ is_numeric($fee) ? \App\Support\Money::format((int) $fee).' '.$feePer : 'to be confirmed' }}. Each driver needs the same details and license photos as the primary renter.
                    <x-site.policy-label :status="$feeStatus" />
                </p>
            </section>
        </form>

        <div>
            <x-site.booking-summary :hold="$hold" :quote="$this->quote">
                <button type="button" wire:click="save" wire:loading.attr="disabled" class="btn-primary mt-4 w-full" data-test="continue">Continue to review <x-site.icon name="arrow-right" /></button>
            </x-site.booking-summary>
            <p class="mt-3 flex gap-2 rounded-2xl border border-ink-200 bg-white p-3 t-caption text-ink-500"><x-site.icon name="shield" class="size-4 text-teal-600" />You can finish booking while verification is pending. Your license must be approved before you pick up the car.</p>
        </div>
    </div>
</div>
