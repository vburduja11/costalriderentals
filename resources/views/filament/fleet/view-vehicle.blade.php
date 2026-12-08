@php
    use App\Support\Money;
    /** @var \App\Models\Vehicle $vehicle */
    /** @var \App\Domain\Fleet\VehicleMoney $money */
    $photos = $vehicle->photos;
    $status = $vehicle->status;
    $monthly = $money->monthly();
    $peak = max(1, ...array_column($monthly, 'cents'));
    $icons = ['service' => 'heroicon-o-check', 'repair' => 'heroicon-o-exclamation-triangle', 'tires' => 'heroicon-o-check',
        'insurance' => 'heroicon-o-shield-check', 'registration' => 'heroicon-o-document-text', 'cleaning' => 'heroicon-o-sparkles', 'other' => 'heroicon-o-wrench'];
@endphp
<x-filament-panels::page>
    <div class="crr-vehicle-top">
        {{-- Gallery --}}
        <section class="crr-card crr-gallery" x-data="{ current: 0 }">
            @if ($photos->isEmpty())
                <div class="crr-gallery__empty">
                    <x-filament::icon icon="heroicon-o-photo" />
                    <p>No photos yet. Add them with Edit.</p>
                </div>
            @else
                <div class="crr-gallery__main">
                    @foreach ($photos as $i => $p)
                        <img src="{{ $p->url() }}" alt="{{ $p->alt ?: $vehicle->title() }}" x-show="current === {{ $i }}" @if ($i) x-cloak @endif>
                    @endforeach
                </div>
                @if ($photos->count() > 1)
                    <div class="crr-gallery__thumbs">
                        @foreach ($photos as $i => $p)
                            <button type="button" x-on:click="current = {{ $i }}" x-bind:class="{ 'is-active': current === {{ $i }} }" aria-label="Photo {{ $i + 1 }}">
                                <img src="{{ $p->url() }}" alt="" loading="lazy">
                            </button>
                        @endforeach
                    </div>
                @endif
            @endif
        </section>

        {{-- Right now --}}
        <section class="crr-card crr-right-now">
            <header class="crr-card__head">
                <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-truck" /></span>
                <h2 class="crr-card__title">Right now</h2>
            </header>
            <div @class(['crr-right-now__status', 'crr-right-now__status--'.$status->tone()])>
                <x-filament::icon :icon="$status->icon()" class="crr-right-now__status-icon" />
                <div>
                    <p class="crr-right-now__status-title">{{ $status->label() }}</p>
                    <p class="crr-right-now__status-sub">
                        @if ($openBlock)
                            {{ $openBlock->reason }} · since {{ $openBlock->starts_at->format('D, M j') }}
                        @else
                            No bookings yet
                        @endif
                    </p>
                </div>
            </div>
            <dl class="crr-facts">
                <div><dt><x-filament::icon icon="heroicon-o-arrow-trending-up" />Mileage</dt><dd>{{ number_format($vehicle->odometer) }} mi</dd></div>
                <div><dt><x-filament::icon icon="heroicon-o-fire" />Fuel</dt><dd>{{ ucfirst($vehicle->fuel_type) }}@if ($vehicle->tank_gallons) · {{ rtrim(rtrim($vehicle->tank_gallons, '0'), '.') }} gal @endif</dd></div>
                <div><dt><x-filament::icon icon="heroicon-o-currency-dollar" />Daily price</dt><dd>{{ Money::format($vehicle->dailyRateCents(), short: true) }}</dd></div>
                <div>
                    <dt><x-filament::icon icon="heroicon-o-shield-check" />Deposit for this type</dt>
                    <dd>
                        @if ($deposit !== null){{ Money::format($deposit, short: true) }}@endif
                        @unless ($depositStatus->isApproved() && $deposit !== null)
                            <x-policy-label :status="$depositStatus" />
                        @endunless
                    </dd>
                </div>
                <div><dt><x-filament::icon icon="heroicon-o-wrench" />Last service</dt>
                    <dd>{{ $lastService ? $lastService->incurred_on->format('M j, Y').($lastService->odometer ? ' · '.number_format($lastService->odometer).' mi' : '') : 'None recorded' }}</dd></div>
            </dl>
        </section>
    </div>

    {{-- Money from this car --}}
    <section class="crr-card">
        <header class="crr-card__head">
            <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-currency-dollar" /></span>
            <h2 class="crr-card__title">Money from this car</h2>
        </header>
        <div class="crr-money-tiles">
            <div class="crr-money-tile crr-money-tile--green"><p>Money in · {{ now()->format('F') }}</p><strong>{{ Money::format($money->moneyInThisMonth(), short: true) }}</strong><span>{{ $money->daysRentedThisMonth() }} of {{ now()->daysInMonth }} days rented</span></div>
            <div class="crr-money-tile crr-money-tile--aqua"><p>Money in · this year</p><strong>{{ Money::format($money->moneyInThisYear(), short: true) }}</strong><span>since Jan 1</span></div>
            <div class="crr-money-tile crr-money-tile--coral"><p>Service costs · this year</p><strong>{{ Money::format($money->costsThisYear(), short: true) }}</strong><span>{{ implode(', ', $money->costTypesThisYear()) ?: 'none yet' }}</span></div>
            <div class="crr-money-tile crr-money-tile--plain"><p>Left after costs</p><strong>{{ ($money->leftAfterCosts() < 0 ? '−' : '').Money::format(abs($money->leftAfterCosts()), short: true) }}</strong><span>this year</span></div>
            <div class="crr-money-tile crr-money-tile--violet"><p>Per rented day</p><strong>{{ $money->perRentedDay() === null ? '—' : Money::format($money->perRentedDay(), short: true) }}</strong><span>average</span></div>
        </div>
        <div class="crr-month-bars" aria-label="Money in by month">
            @foreach ($monthly as $m)
                <div class="crr-month-bar">
                    <span class="crr-month-bar__value">{{ Money::compact($m['cents']) }}</span>
                    <span @class(['crr-month-bar__bar', 'is-current' => $m['current']]) style="height: {{ max(4, round($m['cents'] / $peak * 64)) }}px"></span>
                    <span class="crr-month-bar__label">{{ $m['month'] }}</span>
                </div>
            @endforeach
        </div>
    </section>

    <div class="crr-two-col">
        <section class="crr-card">
            <header class="crr-card__head">
                <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-calendar" /></span>
                <h2 class="crr-card__title">Upcoming bookings</h2>
            </header>
            @if ($bookings->isEmpty())
                <p class="crr-empty">No upcoming bookings.</p>
            @else
                <ul class="crr-list">
                    @foreach ($bookings as $b)
                        <li class="crr-list__row">
                            <div><p class="crr-list__title">{{ $b->customer?->fullName() ?? 'No renter' }} · <x-booking-link :reservation="$b" /></p>
                                <p class="crr-list__sub">{{ $b->pickup_at->format('M j, g:i A') }} – {{ $b->return_at->format('M j, g:i A') }}</p></div>
                            <x-status-badge :tone="$b->status === \App\Enums\ReservationStatus::CheckedOut ? 'success' : 'info'">{{ $b->status === \App\Enums\ReservationStatus::CheckedOut ? 'Out now' : 'Booked' }}</x-status-badge>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($pastBookings->isNotEmpty())
                <h3 class="crr-subtitle">Recent bookings</h3>
                <ul class="crr-list">
                    @foreach ($pastBookings as $b)
                        <li class="crr-list__row">
                            <div><p class="crr-list__title">{{ $b->customer?->fullName() ?? 'No renter' }} · <x-booking-link :reservation="$b" /></p>
                                <p class="crr-list__sub">{{ $b->pickup_at->format('M j') }} – {{ $b->return_at->format('M j, Y') }}</p></div>
                            <x-status-badge tone="neutral">{{ $b->status->label() }}</x-status-badge>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($vehicle->blocks->isNotEmpty())
                <h3 class="crr-subtitle">Blocked dates</h3>
                <ul class="crr-list">
                    @foreach ($vehicle->blocks->take(4) as $b)
                        <li class="crr-list__row">
                            <div><p class="crr-list__title">{{ $b->reason }}</p>
                                <p class="crr-list__sub">{{ $b->starts_at->format('M j, g:i A') }} – {{ $b->ends_at?->format('M j, g:i A') ?? 'until back' }}</p></div>
                            <x-status-badge tone="neutral">Blocked</x-status-badge>
                        </li>
                    @endforeach
                </ul>
            @endif
            <div class="crr-card__foot">{{ $this->blockDatesAction }}</div>
        </section>

        <section class="crr-card">
            <header class="crr-card__head">
                <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-wrench" /></span>
                <h2 class="crr-card__title">Service and damage</h2>
            </header>
            @forelse ($vehicle->costs->take(5) as $c)
                <div class="crr-service-row">
                    <x-filament::icon :icon="$icons[$c->type->value]" @class(['crr-service-row__icon', 'crr-service-row__icon--warn' => $c->type->value === 'repair']) />
                    <div>
                        <p class="crr-list__title">{{ $c->notes ?: $c->type->label() }}</p>
                        <p class="crr-list__sub">{{ $c->incurred_on->format('M j') }}@if ($c->odometer) · {{ number_format($c->odometer) }} mi @endif · {{ Money::format($c->amount_cents, short: true) }}@if ($c->vendor) · {{ $c->vendor }} @endif</p>
                    </div>
                </div>
            @empty
                <p class="crr-empty">No service notes yet.</p>
            @endforelse
            <div class="crr-card__foot">{{ $this->addServiceNoteAction }}</div>
        </section>
    </div>

    <div class="crr-two-col">
        <section class="crr-card" data-test="vehicle-inspections">
            <header class="crr-card__head">
                <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-clipboard-document-check" /></span>
                <h2 class="crr-card__title">Inspections</h2>
            </header>
            @forelse ($inspections as $i)
                <div class="crr-list__row">
                    <div><p class="crr-list__title"><a class="crr-booking-link" href="{{ \App\Filament\Resources\Inspections\InspectionResource::getUrl('view', ['record' => $i]) }}">{{ $i->type->label() }} inspection</a> · <x-booking-link :reservation="$i->reservation" /></p>
                        <p class="crr-list__sub">{{ $i->completed_at->tz(config('app.timezone'))->format('M j, g:i A') }}@if ($i->odometer) · {{ number_format($i->odometer) }} mi @endif · {{ $i->performer?->name ?? '—' }}</p></div>
                    <x-status-badge :tone="$i->damages_count > 0 ? 'warning' : 'success'">{{ $i->damages_count > 0 ? trans_choice('{1}1 damage|[2,*]:count damages', $i->damages_count) : 'No damage' }}</x-status-badge>
                </div>
            @empty
                <p class="crr-empty">No inspections yet.</p>
            @endforelse
        </section>

        <section class="crr-card" data-test="vehicle-damage">
            <header class="crr-card__head">
                <span class="crr-icon-tile crr-icon-tile--trip crr-icon-tile--sm"><x-filament::icon icon="heroicon-o-exclamation-triangle" /></span>
                <h2 class="crr-card__title">Damage history</h2>
            </header>
            @forelse ($damages as $d)
                <div class="crr-list__row">
                    <div><p class="crr-list__title">{{ $d->summary() }}</p>
                        <p class="crr-list__sub">Found at return · {{ $d->inspection->completed_at?->tz(config('app.timezone'))->format('M j, Y') }} · <x-booking-link :reservation="$d->inspection->reservation" />@if ($d->charge_cents) · {{ Money::format($d->charge_cents) }} charged @endif</p></div>
                </div>
            @empty
                <p class="crr-empty">No damage found on a return yet.</p>
            @endforelse
        </section>
    </div>

    <x-filament-actions::modals />
</x-filament-panels::page>
