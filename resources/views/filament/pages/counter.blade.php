@php
    /** @var \App\Filament\Pages\Counter $this */
    use App\Domain\Reservations\ReservationProgress;
    use App\Filament\Resources\Reservations\ReservationResource;
    $board = $this->board();
    $s = $board->counterStats();
    $all = $board->schedule();
    $items = $this->show === 'all' ? $all : $all->where('kind', $this->show === 'returns' ? 'return' : 'pickup');
    $fleet = $board->fleetNow();
    $fleetTotal = max(1, array_sum(array_column($fleet, 'count')));
    $tz = config('app.timezone');
    $tiles = [
        ['tone' => 'teal', 'icon' => 'heroicon-o-arrow-right-end-on-rectangle', 'title' => 'Pickups left today', 'n' => $s['pickupsLeft'], 'sub' => $s['pickupsDone'].' of '.($s['pickupsDone'] + $s['pickupsLeft']).' done'],
        ['tone' => 'coral', 'icon' => 'heroicon-o-arrow-right-start-on-rectangle', 'title' => 'Returns left today', 'n' => $s['returnsLeft'], 'sub' => $s['returnsDone'].' of '.($s['returnsDone'] + $s['returnsLeft']).' done'],
        ['tone' => 'gold', 'icon' => 'heroicon-o-identification', 'title' => 'Drivers to verify', 'n' => $s['toVerify'], 'sub' => $s['verifyToday'].' pick up today'],
        ['tone' => 'red', 'icon' => 'heroicon-o-exclamation-triangle', 'title' => 'Overdue', 'n' => $s['overdue'], 'sub' => $s['overdueSince'] ? 'Was due '.$s['overdueSince']->format('M j g:i A') : 'All on time'],
    ];
    $attention = [
        ['icon' => 'heroicon-o-identification', 'tone' => 'gold', 'title' => 'License reviews', 'sub' => $s['verifyToday'] ? $s['verifyToday'].' before pickup today' : 'Drivers waiting for approval', 'n' => $s['toVerify'], 'url' => \App\Filament\Resources\Customers\CustomerResource::getUrl()],
        ['icon' => 'heroicon-o-pencil', 'tone' => 'violet', 'title' => 'Unsigned agreements', 'sub' => 'Sign on iPad at pickup', 'n' => $this->unsigned(), 'url' => \App\Filament\Resources\Agreements\AgreementResource::getUrl()],
        ['icon' => 'heroicon-o-shield-check', 'tone' => 'blue', 'title' => 'Deposit holds', 'sub' => app(\App\Domain\Deposits\DepositRules::class)->amountsApproved() ? 'On renters’ cards now' : 'Amount not configured', 'n' => $this->depositsHeld(), 'url' => auth()->user()?->can(\App\Enums\StaffPermission::TakePayments->value) ? \App\Filament\Resources\Payments\PaymentResource::getUrl('index', ['tab' => 'hold']) : null],
    ];
@endphp
<x-filament-panels::page>
    {{-- Shared iPad: lock after a few quiet minutes (spec I8). --}}
    <div x-data="{ t: null, reset() { clearTimeout(this.t); this.t = setTimeout(() => $wire.lock(), {{ \App\Filament\Pages\Counter::LOCK_AFTER_MINUTES }} * 60000) } }"
         x-init="reset()" x-on:pointerdown.window="reset()" x-on:keydown.window="reset()" hidden></div>

    <div class="crr-counter">
        <div class="crr-counter__tiles">
            @foreach ($tiles as $t)
                <div class="crr-counter-tile is-{{ $t['tone'] }}">
                    <span class="crr-counter-tile__head"><span class="crr-counter-tile__icon"><x-filament::icon :icon="$t['icon']" /></span>{{ $t['title'] }}</span>
                    <span class="crr-counter-tile__n">{{ $t['n'] }}</span>
                    <span class="crr-counter-tile__sub">{{ $t['sub'] }}</span>
                </div>
            @endforeach
        </div>

        <div class="crr-dash-cols">
            <section class="crr-ws-card" data-test="counter-list">
                <header class="crr-ws-card__head">
                    <span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-key" /></span>
                    <h3>Next up</h3>
                    <div class="crr-cal__modes" role="group" aria-label="Show">
                        @foreach (['all' => 'All '.$all->count(), 'pickups' => 'Pickups', 'returns' => 'Returns'] as $k => $label)
                            <button type="button" wire:click="$set('show', '{{ $k }}')" @class(['is-active' => $this->show === $k])>{{ $label }}</button>
                        @endforeach
                    </div>
                </header>
                @forelse ($items as $item)
                    @php
                        $r = $item['reservation'];
                        $ret = $item['kind'] === 'return';
                        $p = ReservationProgress::for($r);
                        $photo = $r->vehicle?->primaryPhotoUrl() ?? $r->vehicleClass->photoUrl();
                        $late = $ret && $item['at']->isPast();
                    @endphp
                    <div class="crr-counter-row">
                        <span @class(['crr-counter-row__time', 'is-return' => $ret])>{{ $item['at']->tz($tz)->format('g:i') }}<small>{{ $item['at']->tz($tz)->format('A') }}</small></span>
                        <span class="crr-counter-row__photo">@if ($photo)<img src="{{ $photo }}" alt="">@endif</span>
                        <a href="{{ ReservationResource::getUrl('view', ['record' => $r]) }}" class="crr-stack crr-counter-row__who">
                            <span class="crr-person__name crr-person__name--lg">{{ $item['title'] }}</span>
                            <span class="crr-person__sub">{{ $r->vehicle?->title() ?? $r->vehicleClass->name }} · #{{ $r->number }}</span>
                            <span class="crr-counter-row__chips">
                                @if ($late)
                                    <x-status-badge tone="danger" icon="heroicon-o-exclamation-triangle">Overdue {{ $item['at']->diffForHumans(now(), \Carbon\CarbonInterface::DIFF_ABSOLUTE, true, 2) }}</x-status-badge>
                                @elseif ($ret)
                                    <x-status-badge tone="info" icon="heroicon-o-information-circle">Return</x-status-badge>
                                @else
                                    <x-status-badge :tone="$p->driversApproved() ? 'success' : 'warning'" :icon="$p->driversApproved() ? 'heroicon-o-check-circle' : 'heroicon-o-clock'">{{ $p->driversApproved() ? 'Driver verified' : 'License to review' }}</x-status-badge>
                                    <x-status-badge :tone="$p->agreementSigned() ? 'success' : 'neutral'" :icon="$p->agreementSigned() ? 'heroicon-o-check' : 'heroicon-o-information-circle'">{{ $p->agreementSigned() ? 'Signed' : 'Not signed' }}</x-status-badge>
                                    @if ($r->balance_cents > 0)<x-status-badge tone="warning" icon="heroicon-o-banknotes">{{ \App\Support\Money::format($r->balance_cents) }} to pay</x-status-badge>@endif
                                @endif
                            </span>
                        </a>
                        {{ ($this->startAction)(['reservation' => $r->id, 'kind' => $item['kind']]) }}
                    </div>
                @empty
                    <p class="crr-ws-foot">No {{ $this->show === 'all' ? 'pickups or returns' : $this->show }} left today.</p>
                @endforelse
            </section>

            <div class="crr-counter__side">
                <section class="crr-ws-card">
                    <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-exclamation-triangle" /></span><h3>Needs attention</h3></header>
                    @foreach ($attention as $a)
                        <a href="{{ $a['url'] ?? '#' }}" class="crr-counter-att">
                            <span class="crr-counter-att__icon crr-tone--{{ $a['tone'] === 'violet' ? 'indigo' : ($a['tone'] === 'blue' ? 'teal' : $a['tone']) }}"><x-filament::icon :icon="$a['icon']" /></span>
                            <span class="crr-stack"><span class="crr-person__name">{{ $a['title'] }}</span><span class="crr-person__sub">{{ $a['sub'] }}</span></span>
                            <span class="crr-counter-att__n">{{ $a['n'] }}</span>
                            <x-filament::icon icon="heroicon-m-chevron-right" class="crr-dash-tile__chev" />
                        </a>
                    @endforeach
                </section>
                <section class="crr-ws-card">
                    <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-truck" /></span><h3>Fleet right now</h3></header>
                    <ul class="crr-counter-fleet">
                        @foreach ($fleet as $f)
                            <li class="is-{{ $f['tone'] }}"><span>{{ $f['label'] }}</span><strong>{{ $f['count'] }}</strong><small>{{ round($f['count'] / $fleetTotal * 100) }}%</small></li>
                        @endforeach
                    </ul>
                </section>
            </div>
        </div>
    </div>
</x-filament-panels::page>
