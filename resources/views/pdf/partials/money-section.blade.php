@php /** @var array<string, mixed> $section */ @endphp
@switch($section['type'])
    @case('kv')
        <div class="m-card">
            <div class="m-card-h">{{ $section['title'] }}</div>
            <div class="m-card-b">
                <table><tr><td style="padding: 0">
                    <table class="m-kv">
                        @foreach (array_chunk($section['items'], $section['cols']) as $row)
                            <tr>
                                @foreach ($row as $item)
                                    <td style="width: {{ round(100 / $section['cols'], 1) }}%"><span class="lbl">{{ $item['label'] }}</span>{{ $item['value'] }} {!! $tag($item['tag']) !!}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </table>
                </td>
                @if ($section['stamp'] ?? null)<td style="width: 80pt; vertical-align: middle"><div class="m-stamp">{{ $section['stamp'] }}</div></td>@endif
                </tr></table>
                @if ($section['note'] ?? null)<p class="muted" style="margin-top: 3pt">{{ $section['note'] }}</p>@endif
            </div>
        </div>
        @break
    @case('lines')
        <div class="m-card">
            <div class="m-card-h">{{ $section['title'] }}</div>
            <div class="m-card-b">
                @if ($section['bar'] ?? null)
                    @php $all = max(1, $section['bar']['kept'] + $section['bar']['released']); $kept = (int) round($section['bar']['kept'] * 100 / $all); @endphp
                    <table class="m-bar" style="margin-bottom: 4pt"><tr>
                        @if ($kept > 0)<td style="width: {{ $kept }}%; background: #a35a00">Kept {{ \App\Support\Money::format($section['bar']['kept']) }}</td>@endif
                        @if ($kept < 100)<td style="background: #1f9d63">Released {{ \App\Support\Money::format($section['bar']['released']) }}</td>@endif
                    </tr></table>
                @endif
                <table class="m-lines">
                    <tr><th>Description</th><th class="right">Qty × rate</th><th class="right">Amount</th></tr>
                    @forelse ($section['rows'] as [$desc, $sub, $qty, $amount, $rowTag, $tone])
                        <tr class="{{ $tone === 'green' && $loop->last && empty($section['totals']) ? 'hl-green' : $tone }}">
                            <td>{{ $desc }} {!! $tag($rowTag) !!}@if ($sub)<span class="sub">{{ $sub }}</span>@endif</td>
                            <td class="qty">{{ $qty }}</td>
                            <td class="amt">{{ $amount }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="muted">Nothing charged.</td></tr>
                    @endforelse
                    @foreach ($section['totals'] as [$label, $amount, $style])
                        <tr class="{{ $style }}"><td colspan="2">{{ $label }}</td><td class="amt">{{ $amount }}</td></tr>
                    @endforeach
                </table>
            </div>
        </div>
        @break
    @case('steps')
        <div class="m-card">
            <div class="m-card-h">{{ $section['title'] }}</div>
            <div class="m-card-b"><table><tr>
                @foreach ($section['steps'] as $i => $step)
                    <td style="width: {{ round(100 / count($section['steps']), 1) }}%">
                        <span class="m-dot {{ $step['done'] ? 'done' : '' }}">{{ $step['done'] ? '✓' : $i + 1 }}</span><span class="m-step">{{ $step['label'] }}</span>
                        <div class="muted" style="margin-top: 2pt">{{ $step['sub'] }}</div>
                    </td>
                @endforeach
            </tr></table></div>
        </div>
        @break
    @case('list')
        <div class="m-card">
            <div class="m-card-h">{{ $section['title'] }}</div>
            <div class="m-card-b">
                <ul class="m-list" style="margin: 0; padding-left: 10pt">@foreach ($section['items'] as $item)<li>{{ $item }}</li>@endforeach</ul>
                @if ($section['note'] ?? null)<p class="muted">{{ $section['note'] }}</p>@endif
            </div>
        </div>
        @break
    @case('note')
        <div class="m-note {{ $section['tone'] ?? 'muted' }}">
            @if ($section['title'] ?? null)<strong>{{ $section['title'] }}</strong><br>@endif
            {{ $section['text'] }} {!! $tag($section['tag'] ?? null) !!}
        </div>
        @break
    @case('banner')
        <div class="m-banner">{{ $section['text'] }}<span>{{ $section['sub'] }}</span></div>
        @break
@endswitch
