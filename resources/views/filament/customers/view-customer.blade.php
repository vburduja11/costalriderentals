@php
    use App\Enums\DriverApprovalStatus as S;
    use App\Enums\LicenseSide;
    use App\Domain\Drivers\DriverQueue;
    /** @var \App\Models\Customer $customer */
    $customer = $this->record;
    $drivers = $this->drivers();
    $trips = $this->trips();
    $canReview = $this->canReview();
    $tones = ['gold', 'teal', 'indigo', 'green', 'coral'];
    $minAge = $this->minAge();
@endphp
<x-filament-panels::page>
    <div class="crr-two-col crr-two-col--driver">
        <div class="crr-list">
            @forelse ($drivers as $driver)
                @php
                    $open = in_array($driver->approval_status, DriverQueue::OPEN, true);
                    $trip = $driver->reservations->sortBy('pickup_at')->first();
                    $front = $driver->image(LicenseSide::Front);
                    $back = $driver->image(LicenseSide::Back);
                    $age = $trip ? $driver->ageOn(\Carbon\CarbonImmutable::instance($trip->pickup_at)) : null;
                    $expiresOk = $driver->license_expires_on && $trip && $driver->license_expires_on->endOfDay()->gte($trip->return_at);
                    $role = $trip?->pivot->role === 'primary' ? 'Renter' : 'Additional driver';
                @endphp
                <section class="crr-card crr-driver-check" wire:key="driver-{{ $driver->id }}" data-test="driver-{{ $driver->id }}">
                    <header class="crr-card__head crr-card__head--split">
                        <div class="crr-card__head">
                            <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-identification" /></span>
                            <div>
                                <h2 class="crr-card__title">Driver check @if ($drivers->count() > 1)· {{ $driver->fullName() }}@endif</h2>
                                @if ($drivers->count() > 1)<p class="crr-card__note">{{ $role }}</p>@endif
                            </div>
                        </div>
                        <x-status-badge :tone="$driver->approval_status->tone()" :icon="$driver->approval_status->icon()">{{ $driver->approval_status->label() }}</x-status-badge>
                    </header>

                    <div class="crr-driver-check__body">
                        {{-- License photos: hidden until asked, 30 seconds, every view logged --}}
                        <div class="crr-license-photos">
                            @foreach ([$front, $back] as $i => $img)
                                @if ($img)
                                    <div class="crr-license" x-data="{ src: null, left: 0, timer: null,
                                            async show() { this.src = await $wire.reveal({{ $img->id }}); if (! this.src) return; this.left = 30; clearInterval(this.timer);
                                                this.timer = setInterval(() => { if (--this.left <= 0) { this.src = null; clearInterval(this.timer) } }, 1000) } }">
                                        <img x-show="src" x-cloak :src="src" alt="{{ $img->side->label() }} — {{ $driver->fullName() }}" class="crr-license__img" referrerpolicy="no-referrer" draggable="false" x-on:contextmenu.prevent>
                                        <span x-show="src" x-cloak class="crr-license__timer" x-text="`Hides in ${left}s`"></span>
                                        <div x-show="! src" class="crr-license__hidden">
                                            <x-filament::icon icon="heroicon-o-lock-closed" class="crr-license__lock" />
                                            <p>{{ $img->side === LicenseSide::Front ? 'License image hidden' : 'Back of license hidden' }}</p>
                                            @if ($canReview)
                                                <button type="button" class="crr-license__show" x-on:click="show()" data-test="show-{{ $img->side->value }}-{{ $driver->id }}">
                                                    <x-filament::icon icon="heroicon-o-eye" />Show for 30 sec
                                                </button>
                                            @endif
                                        </div>
                                    </div>
                                @elseif ($i === 0)
                                    <div class="crr-license"><div class="crr-license__hidden"><x-filament::icon icon="heroicon-o-photo" class="crr-license__lock" /><p>No photo uploaded</p></div></div>
                                @endif
                            @endforeach
                        </div>

                        {{-- Date of birth and license number: hidden until asked, every look logged --}}
                        <div class="crr-id-details" x-data="{ shown: null, left: 0, timer: null, editing: false, number: '',
                                async show() { this.shown = await $wire.revealDetails({{ $driver->id }}); this.left = 30; clearInterval(this.timer);
                                    this.timer = setInterval(() => { if (--this.left <= 0) { this.shown = null; clearInterval(this.timer) } }, 1000) } }"
                             data-test="id-details-{{ $driver->id }}">
                            <dl class="crr-id-details__list">
                                <div><dt>Date of birth</dt><dd x-text="shown ? (shown.dob ?? '—') : '{{ $driver->birthDate() ? '••/••/••••' : '—' }}'">{{ $driver->birthDate() ? '••/••/••••' : '—' }}</dd></div>
                                <div><dt>License number</dt><dd x-text="shown ? (shown.license ?? 'Not entered') : '{{ $driver->maskedLicenseNumber() ?? 'Not entered' }}'">{{ $driver->maskedLicenseNumber() ?? 'Not entered' }}</dd></div>
                                <div><dt>Issued by</dt><dd>{{ $driver->license_state ?? '—' }}</dd></div>
                            </dl>
                            @if ($canReview)
                                <div class="crr-id-details__actions">
                                    <button type="button" class="crr-license__show" x-show="! shown" x-on:click="show()" data-test="reveal-details-{{ $driver->id }}">
                                        <x-filament::icon icon="heroicon-o-eye" />Show for 30 sec
                                    </button>
                                    <span x-show="shown" x-cloak class="crr-license__timer" x-text="`Hides in ${left}s`"></span>
                                    <button type="button" class="crr-license__show" x-show="! editing" x-on:click="editing = true" data-test="edit-license-{{ $driver->id }}">
                                        <x-filament::icon icon="heroicon-o-pencil-square" />{{ $driver->license_number ? 'Change license number' : 'Enter license number' }}
                                    </button>
                                </div>
                                <form x-show="editing" x-cloak class="crr-id-details__form" x-on:submit.prevent="$wire.saveLicenseNumber({{ $driver->id }}, number).then(() => { editing = false; number = '' })">
                                    <label for="dl-{{ $driver->id }}" class="crr-checks__sub">License number, as printed on the card</label>
                                    <input id="dl-{{ $driver->id }}" x-model="number" type="text" autocomplete="off" maxlength="25" class="crr-input" data-test="license-number-{{ $driver->id }}">
                                    <button type="submit" class="fi-btn crr-btn crr-btn--primary" data-test="save-license-{{ $driver->id }}">Save</button>
                                    <button type="button" class="fi-btn crr-btn" x-on:click="editing = false">Cancel</button>
                                </form>
                            @endif
                        </div>

                        {{-- Checks (Figma 172:8301) --}}
                        <ul class="crr-checks">
                            <li>
                                <x-filament::icon :icon="$front ? 'heroicon-o-check-circle' : 'heroicon-o-x-circle'" @class(['crr-checks__icon', 'is-ok' => $front, 'is-bad' => ! $front]) />
                                <div><p class="crr-checks__title">Photo ID uploaded</p>
                                    <p class="crr-checks__sub">{{ $front && $back ? 'Front and back' : ($front ? 'Front only' : 'Missing') }}@if ($front) · {{ $front->uploaded_at->format('M j') }}@endif</p></div>
                            </li>
                            @foreach (\App\Models\Driver::CHECKS as $key => $label)
                                @php
                                    $hint = match ($key) {
                                        'photo_clear' => 'All four corners and the text are readable',
                                        'name_matches' => $driver->fullName(),
                                        'not_expired' => $driver->license_expires_on ? 'Expires '.$driver->license_expires_on->format('M j, Y').($expiresOk ? ' · valid through return' : ' · BEFORE the return date') : 'No expiry date given',
                                        'age_ok' => ($age !== null ? "{$age} on pickup day" : 'Date of birth missing').($minAge ? " · minimum {$minAge}" : ''),
                                    };
                                    $warn = ($key === 'not_expired' && ! $expiresOk) || ($key === 'age_ok' && $minAge && $age !== null && $age < $minAge);
                                @endphp
                                <li>
                                    <label class="crr-checks__tick">
                                        <input type="checkbox" wire:model="checks.{{ $driver->id }}.{{ $key }}" @disabled(! $open || ! $canReview) data-test="check-{{ $key }}-{{ $driver->id }}">
                                        <div><p class="crr-checks__title">{{ $label }}</p><p @class(['crr-checks__sub', 'is-warn' => $warn])>{{ $hint }}</p></div>
                                    </label>
                                    @if ($key === 'age_ok' && ! $this->policyStatus(1)->isApproved())<x-policy-label :status="$this->policyStatus(1)" />@endif
                                </li>
                            @endforeach
                            <li>
                                <x-filament::icon icon="heroicon-o-clock" class="crr-checks__icon is-later" />
                                <div><p class="crr-checks__title">Photo looks like the renter</p><p class="crr-checks__sub">Compare with the real card at pickup</p></div>
                            </li>
                        </ul>
                    </div>

                    <div class="crr-card__row">
                        <span>How IDs are checked</span>
                        <x-status-badge tone="success" icon="heroicon-o-check-circle">By our staff</x-status-badge>
                    </div>

                    @if ($open && $canReview)
                        <div class="crr-decision">
                            {{ ($this->askForNewPhotoAction)(['driver' => $driver->id]) }}
                            {{ ($this->rejectAction)(['driver' => $driver->id]) }}
                            <button type="button" wire:click="approve({{ $driver->id }})" class="fi-btn fi-size-lg crr-btn crr-btn--primary" data-test="approve-{{ $driver->id }}">
                                <x-filament::icon icon="heroicon-o-user-plus" class="fi-icon" />Approve driver
                            </button>
                        </div>
                    @elseif ($driver->reviewed_at)
                        <p class="crr-card__note">
                            {{ $driver->approval_status->label() }} by {{ $driver->reviewer?->name ?? 'staff' }} · {{ $driver->reviewed_at->timezone(config('app.timezone'))->format('M j, g:i A') }}
                            @if ($driver->rejection_reason) — “{{ $driver->rejection_reason }}”@endif
                        </p>
                    @endif

                    <div class="crr-card__row">
                        <span>Refund if a driver is rejected</span>
                        <x-policy-label :status="$this->policyStatus(7)" />
                    </div>
                </section>
            @empty
                <section class="crr-card"><p class="crr-empty">No drivers on this customer’s bookings yet.</p></section>
            @endforelse

            {{-- Trips --}}
            <section class="crr-card">
                <header class="crr-card__head">
                    <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-truck" /></span>
                    <h2 class="crr-card__title">Trips</h2>
                </header>
                @forelse ($trips as $t)
                    <div class="crr-trip">
                        <div>
                            <p class="crr-checks__title">{{ $t->vehicleClass->displayTitle() }} · <x-booking-link :reservation="$t" /></p>
                            <p class="crr-checks__sub">{{ $t->pickup_at->format('D, M j') }} – {{ $t->return_at->format('D, M j') }} · {{ \App\Support\Money::format((int) $t->paid_cents) }} paid</p>
                        </div>
                        @php
                            [$tone, $label] = match (true) {
                                $t->status === \App\Enums\ReservationStatus::Confirmed && $t->pickup_at->isToday() => ['warning', 'Pickup today'],
                                $t->status === \App\Enums\ReservationStatus::Confirmed => ['info', 'Upcoming'],
                                $t->status === \App\Enums\ReservationStatus::CheckedOut => ['success', 'Renting now'],
                                $t->status === \App\Enums\ReservationStatus::Cancelled => ['neutral', 'Cancelled'],
                                default => ['neutral', ucfirst(str_replace('_', ' ', $t->status->value))],
                            };
                        @endphp
                        <x-status-badge :tone="$tone">{{ $label }}</x-status-badge>
                    </div>
                @empty
                    <p class="crr-empty">No trips yet.</p>
                @endforelse
            </section>

            {{-- Payments across all of the customer's bookings --}}
            @php
                $customerPayments = \App\Models\Payment::query()->with('reservation')->whereIn('reservation_id', $trips->pluck('id'))
                    ->where('purpose', '!=', \App\Enums\PaymentPurpose::DepositHold)->latest('id')->limit(12)->get();
            @endphp
            <section class="crr-card" data-test="customer-payments">
                <header class="crr-card__head">
                    <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-credit-card" /></span>
                    <h2 class="crr-card__title">Payments</h2>
                </header>
                @forelse ($customerPayments as $pay)
                    <div class="crr-trip">
                        <div>
                            <p class="crr-checks__title">{{ $pay->isCash() ? 'Cash' : ($pay->cardLabel() ?? 'Card') }} · <x-booking-link :reservation="$pay->reservation" /></p>
                            <p class="crr-checks__sub">{{ ($pay->paid_at ?? $pay->created_at)->format('M j, Y') }} · {{ \App\Support\Money::format($pay->captured_cents ?: $pay->amount_cents) }}@if ($pay->refunded_cents > 0) · {{ \App\Support\Money::format($pay->refunded_cents) }} refunded @endif</p>
                        </div>
                        <x-status-badge :tone="$pay->voided_at ? 'neutral' : ($pay->status === \App\Enums\PaymentStatus::Succeeded ? 'success' : 'warning')">{{ $pay->voided_at ? 'Voided' : $pay->status->label() }}</x-status-badge>
                    </div>
                @empty
                    <p class="crr-empty">No payments yet.</p>
                @endforelse
            </section>
        </div>

        <div class="crr-list">
            {{-- Profile --}}
            <section class="crr-card">
                <div class="crr-person crr-person--lg">
                    <span class="crr-avatar crr-avatar--lg crr-tone--{{ $tones[$customer->id % count($tones)] }}">{{ mb_strtoupper(mb_substr($customer->first_name, 0, 1).mb_substr($customer->last_name, 0, 1)) }}</span>
                    <span>
                        <span class="crr-person__name crr-person__name--lg">{{ $customer->fullName() }}</span>
                        <span class="crr-person__sub">{{ $trips->where('status', '!=', \App\Enums\ReservationStatus::Cancelled)->count() <= 1 ? 'First rental' : $trips->count().' rentals' }}</span>
                    </span>
                </div>
                <ul class="crr-facts crr-facts--contact">
                    @if ($customer->phone)<li><x-filament::icon icon="heroicon-o-phone" /><a href="tel:{{ $customer->phone }}">{{ $customer->phone }}</a></li>@endif
                    <li><x-filament::icon icon="heroicon-o-envelope" /><a href="mailto:{{ $customer->email }}">{{ $customer->email }}</a></li>
                    <li><x-filament::icon icon="heroicon-o-calendar" />Booked {{ $customer->created_at->format('M j, Y') }}</li>
                </ul>
                @if ($customer->is_blocked)<x-status-badge tone="danger" icon="heroicon-o-no-symbol">Do not rent · {{ $customer->blocked_reason }}</x-status-badge>@endif
            </section>

            {{-- Staff notes --}}
            <section class="crr-card">
                <header class="crr-card__head">
                    <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-pencil" /></span>
                    <h2 class="crr-card__title">Staff notes</h2>
                </header>
                <div class="crr-note">{{ $customer->notes ?: 'No notes yet.' }}</div>
            </section>

            {{-- Privacy --}}
            <section class="crr-card">
                <p class="crr-privacy"><x-filament::icon icon="heroicon-o-lock-closed" />License images are hidden by default and every view is logged.</p>
                <div class="crr-card__row">
                    <span>How long we keep images</span>
                    <x-policy-label :status="$this->policyStatus(4)" />
                </div>
            </section>
        </div>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
