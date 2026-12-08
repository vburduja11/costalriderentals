@php
    /** @var \App\Filament\Pages\Dashboard $this */
    use App\Domain\Reservations\ReservationProgress;
    use App\Filament\Resources\Reservations\ReservationResource;
    use App\Support\Money;
    $board = $this->board();
    $next = $board->nextUp();
    $stats = $board->stats();
    $schedule = $board->schedule();
    $needs = $board->needsYou();
    $tz = config('app.timezone');
    $url = fn (?string $tab = null) => ReservationResource::getUrl('index', ['tab' => $tab ?? 'all']);
    $tiles = [
        ['n' => $stats['pickups'], 'title' => 'Pickups today', 'sub' => $stats['nextPickup'] ? 'Next at '.$stats['nextPickup']->format('g:i A') : 'None left today', 'icon' => 'heroicon-o-arrow-right-end-on-rectangle', 'tone' => 'teal', 'url' => $url('pickups')],
        ['n' => $stats['returns'], 'title' => 'Returns today', 'sub' => $stats['nextReturn'] ? 'Next at '.$stats['nextReturn']->format('g:i A') : 'None left today', 'icon' => 'heroicon-o-arrow-right-start-on-rectangle', 'tone' => 'coral', 'url' => $url('returns')],
        ['n' => $stats['late'], 'title' => 'Late returns', 'sub' => $stats['lateText'] ?? 'All on time', 'icon' => 'heroicon-o-exclamation-triangle', 'tone' => 'danger', 'url' => $url('out')],
        ['n' => $stats['ready'], 'title' => 'Cars ready', 'sub' => 'of '.$stats['fleet'].' in the fleet', 'icon' => 'heroicon-o-truck', 'tone' => 'green', 'url' => \App\Filament\Resources\Vehicles\VehicleResource::getUrl()],
    ];
@endphp
<x-filament-panels::page>
    <div class="crr-dash">
        @if ($next)
            @php
                $r = $next['reservation'];
                $isReturn = $next['kind'] === 'return';
                $late = $isReturn && $next['at']->isPast();
                $p = ReservationProgress::for($r);
                $photo = $r->vehicle?->primaryPhotoUrl() ?? $r->vehicleClass->photoUrl();
                $chips = $isReturn ? [] : [
                    [$p->isPaid(), $p->isPaid() ? 'Paid '.Money::format($r->paid_cents - $r->refunded_cents) : Money::format($r->balance_cents).' to pay'],
                    [$p->driversApproved(), $p->driversApproved() ? 'Driver approved' : 'License to review'],
                    [$r->vehicle_id !== null, $r->vehicle_id !== null ? 'Car assigned' : 'No car assigned'],
                    [$p->agreementSigned(), $p->agreementSigned() ? 'Agreement signed' : 'Agreement not signed'],
                ];
            @endphp
            <section class="crr-nextup" data-test="next-up">
                <div class="crr-nextup__photo">@if ($photo)<img src="{{ $photo }}" alt="">@else<x-filament::icon icon="heroicon-o-truck" />@endif</div>
                <div class="crr-nextup__body">
                    <p @class(['crr-nextup__eyebrow', 'is-late' => $late])>
                        <x-filament::icon icon="heroicon-o-clock" />
                        @php $mins = (int) ceil(now()->diffInMinutes($next['at'], false)); @endphp
                        {{ $late ? 'Late return · was due '.$next['at']->tz($tz)->format('g:i A')
                            : 'Next up · '.($isReturn ? 'Return' : 'Pickup').' at '.$next['at']->tz($tz)->format('g:i A').' · '.($mins <= 0 ? 'now' : ($mins < 60 ? "in {$mins} min" : 'in '.intdiv($mins, 60).' hr'.($mins % 60 ? ' '.($mins % 60).' min' : ''))) }}
                    </p>
                    <h2 class="crr-nextup__name">{{ $r->customer?->fullName() ?? '#'.$r->number }}</h2>
                    <p class="crr-nextup__car">{{ $r->vehicle?->title() ?? $r->vehicleClass->name }} · {{ $r->pickup_at->format('D M j') }} – {{ $r->return_at->format('D M j') }} · #{{ $r->number }}</p>
                    @if ($chips)
                        <div class="crr-nextup__chips">
                            @foreach ($chips as [$ok, $label])
                                <span @class(['crr-nextup__chip', 'is-warn' => ! $ok])><x-filament::icon :icon="$ok ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle'" />{{ $label }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
                <div class="crr-nextup__actions">
                    @if ($late)
                        <x-filament::button tag="a" :href="ReservationResource::getUrl('view', ['record' => $r])" size="lg" class="crr-btn crr-btn--accent">Open booking</x-filament::button>
                    @else
                        {{ ($this->startAction)(['reservation' => $r->id, 'kind' => $next['kind']]) }}
                    @endif
                    @if ($r->customer?->phone)
                        <x-filament::button tag="a" href="tel:{{ preg_replace('/[^\d+]/', '', $r->customer->phone) }}" size="lg" icon="heroicon-o-phone" class="crr-btn crr-btn--light">Call {{ $r->customer->first_name }}</x-filament::button>
                    @endif
                </div>
            </section>
        @endif

        <div class="crr-dash-tiles">
            @foreach ($tiles as $t)
                <a href="{{ $t['url'] }}" class="crr-dash-tile">
                    <span class="crr-dash-tile__icon crr-tone--{{ $t['tone'] }}"><x-filament::icon :icon="$t['icon']" /></span>
                    <span class="crr-stack">
                        <span class="crr-dash-tile__n">{{ $t['n'] }}</span>
                        <span class="crr-dash-tile__title">{{ $t['title'] }}</span>
                        <span class="crr-dash-tile__sub">{{ $t['sub'] }}</span>
                    </span>
                    <x-filament::icon icon="heroicon-m-chevron-right" class="crr-dash-tile__chev" />
                </a>
            @endforeach
        </div>

        <div class="crr-dash-cols">
            <section class="crr-ws-card" data-test="schedule">
                <header class="crr-ws-card__head">
                    <span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-calendar" /></span>
                    <h3>Today’s schedule</h3>
                    <a href="{{ $url('today') }}" class="crr-dash-link"><x-filament::icon icon="heroicon-m-arrow-right" />See all</a>
                </header>
                @forelse ($schedule as $item)
                    <a href="{{ ReservationResource::getUrl('view', ['record' => $item['reservation']]) }}" @class(['crr-sched', 'is-return' => $item['kind'] === 'return'])>
                        <span class="crr-sched__time">{{ $item['at']->format('g:i A') }}</span>
                        <x-filament::icon :icon="$item['kind'] === 'return' ? 'heroicon-o-arrow-right-start-on-rectangle' : 'heroicon-o-arrow-right-end-on-rectangle'" class="crr-sched__icon" />
                        <span class="crr-stack crr-sched__who">
                            <span class="crr-person__name">{{ $item['title'] }}</span>
                            <span class="crr-person__sub">{{ $item['subtitle'] }}</span>
                        </span>
                        <x-status-badge :tone="$item['badge']['tone']" :icon="$item['badge']['tone'] === 'success' || $item['badge']['label'] === 'Next up' ? 'heroicon-o-check-circle' : 'heroicon-o-clock'">{{ $item['badge']['label'] }}</x-status-badge>
                    </a>
                @empty
                    <p class="crr-ws-foot">Nothing booked for today.</p>
                @endforelse
            </section>

            <section class="crr-ws-card crr-needs" data-test="needs-you">
                <header class="crr-ws-card__head">
                    <span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-exclamation-triangle" /></span>
                    <h3>Needs you</h3>
                </header>
                @forelse ($needs as $n)
                    @php
                        $href = match ($n['action']) {
                            'call' => $n['reservation']?->customer?->phone ? 'tel:'.preg_replace('/[^\d+]/', '', $n['reservation']->customer->phone) : null,
                            'refunds' => \App\Filament\Resources\Payments\PaymentResource::getUrl('index', ['tab' => 'refunds']),
                            default => null,
                        } ?? ($n['reservation'] ? ReservationResource::getUrl('view', ['record' => $n['reservation']]) : null);
                        $label = ['call' => 'Call renter', 'driver' => 'Review', 'deposit' => 'Review', 'payment' => 'Open', 'pay-link' => 'Open', 'job' => 'Assign', 'refunds' => 'Open'][$n['action']] ?? 'Open';
                    @endphp
                    <div @class(['crr-needs__item', 'is-'.$n['tone']])>
                        <x-filament::icon :icon="'heroicon-o-'.$n['icon']" class="crr-needs__icon" />
                        <span class="crr-stack crr-needs__text">
                            <span class="crr-needs__title">{{ $n['title'] }}</span>
                            <span class="crr-person__sub">{{ $n['body'] }}</span>
                        </span>
                        @if ($href)
                            <x-filament::button tag="a" :href="$href" color="gray" :icon="$n['action'] === 'call' ? 'heroicon-o-phone' : null" class="crr-needs__btn">{{ $label }}</x-filament::button>
                        @endif
                    </div>
                @empty
                    <p class="crr-ws-foot">Nothing waiting. Nice.</p>
                @endforelse
            </section>
        </div>
    </div>
</x-filament-panels::page>
