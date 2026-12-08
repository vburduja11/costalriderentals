@php
    /** @var \App\Filament\Pages\ReservationCalendar $this */
    use App\Filament\Resources\Reservations\ReservationResource;
    $data = $this->data();
    $open = fn (int $id) => ReservationResource::getUrl('view', ['record' => $id]);
@endphp
<x-filament-panels::page>
    <div class="crr-cal">
        <div class="crr-cal__bar">
            <button type="button" class="crr-cal__nav" wire:click="shift(-1)" aria-label="Previous"><x-filament::icon icon="heroicon-m-chevron-left" /></button>
            <h2 class="crr-cal__title" data-test="calendar-title">{{ $this->heading() }}</h2>
            <button type="button" class="crr-cal__nav" wire:click="shift(1)" aria-label="Next"><x-filament::icon icon="heroicon-m-chevron-right" /></button>
            <button type="button" class="crr-cal__today" wire:click="today">Today</button>
            <div class="crr-cal__modes" role="group" aria-label="View">
                @foreach (['day' => 'Day', 'week' => 'Week', 'month' => 'Month'] as $m => $label)
                    <button type="button" wire:click="setMode('{{ $m }}')" @class(['is-active' => $this->mode === $m]) aria-pressed="{{ $this->mode === $m ? 'true' : 'false' }}">{{ $label }}</button>
                @endforeach
            </div>
        </div>
        <ul class="crr-cal__legend">
            <li class="is-pickup">Pickup</li><li class="is-return">Return</li><li class="is-rental">On rental</li><li class="is-maintenance">Maintenance</li><li class="is-overdue">Overdue</li>
        </ul>

        @if ($this->mode === 'month')
            <div class="crr-cal-month" data-test="calendar-month">
                @foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dow)<div class="crr-cal-month__dow">{{ $dow }}</div>@endforeach
                @foreach ($data['weeks'] as $week)
                    @foreach ($week as $day)
                        <div @class(['crr-cal-month__day', 'is-out' => ! $day['inMonth'], 'is-today' => $day['isToday']])>
                            <span class="crr-cal-month__num">{{ $day['date']->day }}</span>
                            @foreach (array_slice($day['events'], 0, 3) as $e)
                                @if ($e['reservation'])
                                    <a href="{{ $open($e['reservation']) }}" class="crr-cal-chip is-{{ $e['kind'] }}">{{ $e['label'] }}</a>
                                @else
                                    <span class="crr-cal-chip is-{{ $e['kind'] }}">{{ $e['label'] }}</span>
                                @endif
                            @endforeach
                            @if (count($day['events']) > 3)
                                <button type="button" class="crr-cal-chip is-more" wire:click="$set('date', '{{ $day['date']->format('Y-m-d') }}'); $set('mode', 'day')">+ {{ count($day['events']) - 3 }} more</button>
                            @endif
                        </div>
                    @endforeach
                @endforeach
            </div>
        @else
            @php $cols = $this->mode === 'day' ? 24 : 7; $s = $this->start(); @endphp
            <div class="crr-cal-tl" style="--cols: {{ $cols }}" data-test="calendar-timeline"
                 x-data="{ drag: null, over: null }">
                <div class="crr-cal-tl__head">
                    <div class="crr-cal-tl__car">Car</div>
                    <div class="crr-cal-tl__cols">
                        @for ($i = 0; $i < $cols; $i++)
                            <div @class(['is-today' => $this->mode === 'week' && $s->addDays($i)->isToday()])>{{ $this->mode === 'day' ? $s->addHours($i)->format('ga') : $s->addDays($i)->format('D j') }}</div>
                        @endfor
                    </div>
                </div>
                @forelse ($data['rows'] as $row)
                    <div class="crr-cal-tl__row" wire:key="row-{{ $row['vehicle']?->id ?? 'none-'.$row['classId'] }}"
                         @if ($row['vehicle'])
                             x-on:dragover.prevent="if (drag && drag.cls === {{ $row['classId'] }}) over = {{ $row['vehicle']->id }}"
                             x-on:dragleave="over = null"
                             x-on:drop.prevent="if (drag && drag.cls === {{ $row['classId'] }}) $wire.moveTo(drag.id, {{ $row['vehicle']->id }}); drag = null; over = null"
                             x-bind:class="{ 'is-over': over === {{ $row['vehicle']->id }} }"
                         @endif>
                        <div class="crr-cal-tl__car">
                            <span class="crr-person__name">{{ $row['label'] }}</span>
                            <span class="crr-person__sub">{{ $row['sub'] }}</span>
                        </div>
                        <div class="crr-cal-tl__cols crr-cal-tl__track">
                            @foreach ($row['bars'] as $bar)
                                @if ($bar['reservation'])
                                    <a href="{{ $open($bar['reservation']) }}" class="crr-cal-bar is-{{ $bar['tone'] }}" style="grid-column: {{ $bar['start'] + 1 }} / span {{ $bar['span'] }}"
                                       @if ($bar['movable']) draggable="true" x-on:dragstart="drag = { id: {{ $bar['reservation'] }}, cls: {{ $row['classId'] }} }" x-on:dragend="drag = null" @endif
                                       data-test="bar-{{ $bar['reservation'] }}" title="{{ $bar['label'] }}">{{ $bar['label'] }}</a>
                                @else
                                    <span class="crr-cal-bar is-{{ $bar['tone'] }}" style="grid-column: {{ $bar['start'] + 1 }} / span {{ $bar['span'] }}">{{ $bar['label'] }}</span>
                                @endif
                            @endforeach
                        </div>
                    </div>
                @empty
                    <p class="crr-ws-foot">No cars in the fleet yet.</p>
                @endforelse
            </div>
        @endif
    </div>
</x-filament-panels::page>
