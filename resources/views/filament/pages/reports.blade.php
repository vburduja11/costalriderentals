@php
    use App\Support\Money;
    $report = $this->data();
    $cars = $report->cars();
    $money = $report->moneyIn();
    $prevMoney = $report->moneyIn($report->prevFrom, $report->prevTo);
    $rentals = $report->rentals();
    $prevRentals = $report->rentals($report->prevFrom, $report->prevTo);
    $avg = $report->averageDays();
    $prevAvg = $report->averageDays($report->prevFrom, $report->prevTo);
    $short = fn (int $c) => abs($c) >= 100000 ? '$'.number_format($c / 100000, 1).'k' : Money::format($c);
    $tones = ['#0e8a9b', '#7c3aed', '#f06a43', '#e8b96a', '#3b82f6', '#13795b'];
    $sources = $report->bySource();
@endphp
<x-filament-panels::page>
    <div class="crr-rep" data-test="reports">
        <div class="crr-rep__bar">
            <nav class="crr-rep__tabs" aria-label="Report">
                <button type="button" wire:click="$set('tab', 'overview')" @class(['is-active' => $tab === 'overview'])>Overview</button>
                <button type="button" wire:click="$set('tab', 'cars')" @class(['is-active' => $tab === 'cars'])>Every car <span>{{ $cars->count() }}</span></button>
            </nav>
            <div class="crr-seg" role="group" aria-label="Time range">
                @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month'] as $m => $label)
                    <button type="button" wire:click="$set('mode', '{{ $m }}')" @class(['is-active' => $mode === $m])>{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <p class="crr-rep__period">{{ $report->label() }}</p>

        @if ($tab === 'overview')
            <div class="crr-rep__tiles">
                <div class="crr-rep-tile"><span class="crr-rep-tile__icon is-green"><x-filament::icon icon="heroicon-o-currency-dollar" /></span><p class="crr-rep-tile__label">Money in</p>
                    <p class="crr-rep-tile__n">{{ Money::format($money) }}</p>
                    <p class="crr-rep-tile__sub {{ $money >= $prevMoney ? 'is-up' : 'is-down' }}">{{ $prevMoney > 0 ? sprintf('%+d%%', round(($money - $prevMoney) * 100 / $prevMoney)) : ($money > 0 ? 'New' : 'No change') }} {{ $report->prevLabel() }}</p></div>
                <div class="crr-rep-tile"><span class="crr-rep-tile__icon"><x-filament::icon icon="heroicon-o-calendar-days" /></span><p class="crr-rep-tile__label">Rentals</p>
                    <p class="crr-rep-tile__n">{{ $rentals }}</p>
                    <p class="crr-rep-tile__sub {{ $rentals >= $prevRentals ? 'is-up' : 'is-down' }}">{{ sprintf('%+d', $rentals - $prevRentals) }} {{ $report->prevLabel() }} · {{ $sources['web'] }} online, {{ $sources['phone'] }} phone, {{ $sources['walk_in'] }} walk-in</p></div>
                <div class="crr-rep-tile"><span class="crr-rep-tile__icon is-violet"><x-filament::icon icon="heroicon-o-truck" /></span><p class="crr-rep-tile__label">Cars rented out</p>
                    <p class="crr-rep-tile__n">{{ $report->utilization() }}%</p><p class="crr-rep-tile__sub is-up">of days {{ $mode === 'month' ? 'this month' : ($mode === 'week' ? 'this week' : 'today') }}</p></div>
                <div class="crr-rep-tile"><span class="crr-rep-tile__icon is-gold"><x-filament::icon icon="heroicon-o-clock" /></span><p class="crr-rep-tile__label">Average rental</p>
                    <p class="crr-rep-tile__n">{{ $avg === null ? '—' : $avg.' days' }}</p>
                    <p class="crr-rep-tile__sub">{{ $avg === null || $prevAvg === null ? 'No rentals to compare' : (abs($avg - $prevAvg) < 0.3 ? 'about the same' : ($avg > $prevAvg ? 'longer than' : 'shorter than').' '.str_replace('vs ', '', $report->prevLabel())) }}</p></div>
            </div>

            <div class="crr-rep__grid">
                <section class="crr-ws-card">
                    <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-chart-bar" /></span><h3>Money in by {{ $mode === 'month' ? 'week' : 'day' }}</h3></header>
                    @php $bars = $report->chart(); $max = max(1, max(array_column($bars, 'cents'))); @endphp
                    <div class="crr-rep-chart" role="img" aria-label="Money in by {{ $mode === 'month' ? 'week' : 'day' }}">
                        @foreach ($bars as $bar)
                            <div class="crr-rep-chart__col">
                                <span class="crr-rep-chart__v">{{ $short($bar['cents']) }}</span>
                                <span @class(['crr-rep-chart__bar', 'is-current' => $bar['current']]) style="height: {{ max(2, (int) round(max(0, $bar['cents']) * 100 / $max)) }}%"></span>
                                <span class="crr-rep-chart__l">{{ $bar['label'] }}</span>
                            </div>
                        @endforeach
                    </div>
                </section>
                <section class="crr-ws-card">
                    <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-arrow-trending-up" /></span><h3>Most popular</h3></header>
                    @forelse ($report->popular() as $i => $p)
                        <div class="crr-rep-share"><p><span>{{ $p['name'] }}</span><strong>{{ $p['percent'] }}%</strong></p>
                            <span class="crr-rep-share__track"><span style="width: {{ $p['percent'] }}%; background: {{ $tones[$i % 6] }}"></span></span></div>
                    @empty
                        <p class="crr-ws-muted">No rentals in this period yet.</p>
                    @endforelse
                </section>
            </div>

            <section class="crr-ws-card">
                <header class="crr-ws-card__head crr-rep__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-truck" /></span><h3>Busiest cars {{ $mode === 'month' ? 'this month' : ($mode === 'week' ? 'this week' : 'today') }}</h3>
                    <button type="button" class="crr-rep__see" wire:click="$set('tab', 'cars')">See every car</button></header>
                <div class="crr-rep-busy">
                    @foreach ($cars->sortByDesc('days')->filter(fn ($c) => $c['days'] > 0)->take(3) as $c)
                        <div><strong>{{ $c['vehicle']->title() }} · {{ $c['vehicle']->unit_number }}</strong><span>{{ $c['days'] }} of {{ $report->days() }} days rented · {{ Money::format($c['cents']) }}</span></div>
                    @endforeach
                    @if ($cars->where('days', '>', 0)->isEmpty())<p class="crr-ws-muted">No car was rented in this period.</p>@endif
                </div>
            </section>
        @else
            @php $idle = $cars->where('percent', '<', 30)->count(); $total = (int) $cars->sum('cents'); @endphp
            <div class="crr-rep__tiles">
                <div class="crr-rep-tile"><span class="crr-rep-tile__icon is-green"><x-filament::icon icon="heroicon-o-currency-dollar" /></span><p class="crr-rep-tile__label">Money in from all cars</p><p class="crr-rep-tile__n">{{ Money::format($total) }}</p><p class="crr-rep-tile__sub">{{ $report->label() }}</p></div>
                <div class="crr-rep-tile"><span class="crr-rep-tile__icon"><x-filament::icon icon="heroicon-o-truck" /></span><p class="crr-rep-tile__label">Average per car</p><p class="crr-rep-tile__n">{{ Money::format($cars->count() ? intdiv($total, $cars->count()) : 0) }}</p><p class="crr-rep-tile__sub">per car</p></div>
                <div class="crr-rep-tile"><span class="crr-rep-tile__icon is-violet"><x-filament::icon icon="heroicon-o-calendar-days" /></span><p class="crr-rep-tile__label">Cars rented out</p><p class="crr-rep-tile__n">{{ $report->utilization() }}%</p><p class="crr-rep-tile__sub">of days</p></div>
                <div class="crr-rep-tile"><span class="crr-rep-tile__icon is-red"><x-filament::icon icon="heroicon-o-exclamation-triangle" /></span><p class="crr-rep-tile__label">Cars sitting idle</p><p class="crr-rep-tile__n {{ $idle ? 'is-red' : '' }}">{{ $idle }}</p><p class="crr-rep-tile__sub">under 30% of days</p></div>
            </div>

            <section class="crr-ws-card crr-rep-table" data-test="every-car">
                <table>
                    <thead><tr><th>Car</th><th>Days rented</th><th>Money in</th><th>Service costs</th><th>Left after costs</th><th>Per rented day</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($cars as $c)
                        @php $v = $c['vehicle']; $tone = match ($c['verdict']) { 'Sitting idle' => 'danger', 'Average' => 'gray', default => 'success' }; @endphp
                        <tr>
                            <td><div class="crr-rep-car">@if ($v->primaryPhotoUrl())<img src="{{ $v->primaryPhotoUrl() }}" alt="">@endif<span><strong>{{ $v->title() }}</strong><small>{{ $v->unit_number }} · {{ $v->vehicleClass->name }}</small></span></div></td>
                            <td><strong>{{ $c['days'] }} of {{ $report->days() }} days · {{ $c['percent'] }}%</strong><span class="crr-rep-share__track"><span style="width: {{ $c['percent'] }}%; background: {{ $c['percent'] < 30 ? '#f06a43' : ($c['percent'] >= 60 ? '#13795b' : '#0e8a9b') }}"></span></span></td>
                            <td class="is-num">{{ Money::format($c['cents']) }}</td>
                            <td class="is-num {{ $c['costs'] ? 'is-cost' : '' }}">{{ $c['costs'] ? Money::format($c['costs']) : '—' }}</td>
                            <td class="is-num is-net {{ $c['net'] < 0 ? 'is-cost' : '' }}">{{ Money::format($c['net']) }}</td>
                            <td class="is-num">{{ $c['perDay'] === null ? '—' : Money::format($c['perDay']) }}</td>
                            <td><x-filament::badge :color="$tone">{{ $c['verdict'] }}</x-filament::badge></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                <p class="crr-rep-table__foot">Showing {{ $cars->count() }} {{ str('car')->plural($cars->count()) }} · sorted by money in</p>
            </section>

            <div class="crr-rep__grid crr-rep__grid--even">
                <section class="crr-ws-card">
                    <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-exclamation-triangle" /></span><h3>Cars to watch</h3></header>
                    @forelse ($report->toWatch() as $w)
                        <div class="crr-rep-watch"><strong>{{ $w['title'] }}</strong><p>{{ $w['body'] }}</p></div>
                    @empty
                        <p class="crr-ws-muted">Every car is earning its keep.</p>
                    @endforelse
                </section>
                <section class="crr-ws-card">
                    <header class="crr-ws-card__head"><span class="crr-ws-card__icon"><x-filament::icon icon="heroicon-o-chart-bar" /></span><h3>Money in by vehicle type</h3></header>
                    @php $byType = $cars->groupBy(fn ($c) => $c['vehicle']->vehicleClass->name)->map(fn ($g) => ['cents' => (int) $g->sum('cents'), 'cars' => $g->count()])->sortByDesc('cents'); $top = max(1, (int) $byType->max('cents')); @endphp
                    @foreach ($byType as $name => $t)
                        <div class="crr-rep-share"><p><span>{{ $name }} · {{ $t['cars'] }} {{ str('car')->plural($t['cars']) }}</span><strong>{{ Money::format($t['cents']) }}</strong></p>
                            <span class="crr-rep-share__track"><span style="width: {{ (int) round(max(0, $t['cents']) * 100 / $top) }}%; background: {{ $tones[$loop->index % 6] }}"></span></span></div>
                    @endforeach
                </section>
            </div>
            <p class="crr-rep__note"><x-filament::icon icon="heroicon-o-information-circle" /> “Left after costs” only counts service and repairs logged in the app. Loan payments, insurance and other overhead are not included.</p>
        @endif
    </div>
</x-filament-panels::page>
