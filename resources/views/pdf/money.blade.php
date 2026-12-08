@php
    /** Figma "Documents & PDFs" 03/04: one template for the booking and money documents. @var array<string, mixed> $doc */
    $b = $doc['business'];
    $h = $doc['hero'];
    $logo = is_file(public_path('images/site/logo-email.png')) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/site/logo-email.png'))) : null;
    $tag = fn (?string $t) => $t ? '<span class="tag">'.e($t).'</span>' : '';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $doc['title'] }} {{ $doc['number'] }}</title>
    @include('pdf.partials.styles')
    <style>
        body { font-size: 7.6pt; }
        .m-head td { vertical-align: bottom; }
        .m-title { font-size: 12pt; font-weight: bold; text-transform: uppercase; letter-spacing: .02em; text-align: right; }
        .m-meta { font-size: 6.6pt; color: #5b6b82; text-align: right; }
        .m-biz { font-size: 6.2pt; color: #5b6b82; margin: 6pt 0 8pt; }
        .m-hero { background: #0b1f3f; color: #fff; border-radius: 5pt; padding: 10pt 12pt; margin-bottom: 8pt; }
        .m-hero td { vertical-align: middle; padding: 0; }
        .m-eyebrow { font-size: 5.6pt; letter-spacing: .08em; text-transform: uppercase; color: #5fd3e0; }
        .m-hero-title { font-size: 14pt; font-weight: bold; margin: 2pt 0; }
        .m-hero-sub { font-size: 6.4pt; color: #c8d5e6; }
        .m-amount { font-size: 18pt; font-weight: bold; text-align: right; }
        .m-badge { margin-left: auto; }
        .m-badge td { font-size: 6pt; font-weight: bold; letter-spacing: .05em; padding: 2pt 6pt; border-radius: 3pt; color: #ffffff; background: #13795b; }
        .m-badge.teal td { background: #00798a; } .m-badge.amber td { background: #b45309; }
        .m-card { border: .6pt solid #dde6ef; border-radius: 4pt; margin-bottom: 8pt; page-break-inside: avoid; }
        .m-card-h { background: #f3f7fa; padding: 4pt 8pt; font-size: 6pt; font-weight: bold; letter-spacing: .06em; text-transform: uppercase; border-bottom: .6pt solid #dde6ef; }
        .m-card-b { padding: 6pt 8pt; }
        .m-kv td { padding: 2pt 6pt 4pt 0; }
        .m-kv .lbl { display: block; font-size: 5.4pt; margin-bottom: 1.5pt; }
        .m-kv .tag, .m-lines .tag, .m-note .tag { font-size: 5.6pt; padding: 0 3pt; }
        .m-lines th { font-size: 5.4pt; text-transform: uppercase; color: #5b6b82; font-weight: normal; border-bottom: .5pt solid #dde6ef; padding: 2pt 0; }
        .m-lines td { border-bottom: .4pt solid #edf2f6; padding: 3pt 0; }
        .m-lines .sub { display: block; font-size: 5.8pt; color: #5b6b82; }
        .m-lines .qty { color: #5b6b82; text-align: right; width: 90pt; font-family: 'DejaVu Sans Mono', monospace; font-size: 6.6pt; }
        .m-lines .amt { text-align: right; width: 70pt; font-family: 'DejaVu Sans Mono', monospace; }
        .m-lines tr.total td { font-weight: bold; background: #f3f7fa; padding-left: 4pt; }
        .m-lines tr.strong td { font-weight: bold; }
        .m-lines tr.green td, .green { color: #13795b; }
        .m-lines tr.amber td { color: #a35a00; }
        .m-lines tr.hl-green td { background: #e7f6ee; color: #13795b; font-weight: bold; }
        .m-bar td { padding: 0; height: 10pt; font-size: 5.6pt; color: #fff; text-align: center; font-weight: bold; }
        .m-step { font-weight: bold; }
        .m-dot { font-weight: bold; color: #9fb0c4; margin-right: 2pt; }
        .m-dot.done { color: #00798a; }
        .m-list li { margin-bottom: 3pt; }
        .m-note { border-radius: 4pt; padding: 5pt 8pt; margin-bottom: 8pt; }
        .m-note.amber { background: #fff4da; color: #8a5300; } .m-note.teal { background: #e6f6f8; color: #00606e; } .m-note.muted { background: #f3f7fa; color: #5b6b82; }
        .m-banner { background: #0b1f3f; color: #fff; border-radius: 5pt; padding: 10pt 12pt; font-size: 10pt; font-weight: bold; }
        .m-banner span { display: block; font-size: 6.4pt; color: #5fd3e0; font-weight: normal; margin-top: 2pt; }
        .m-stamp { border: 1.6pt solid #13795b; color: #13795b; border-radius: 4pt; padding: 3pt 8pt; font-size: 15pt; font-weight: bold; text-align: center; transform: rotate(-8deg); width: 60pt; }
    </style>
</head>
<body>
<div class="footer"><table><tr>
    <td>{{ $b['name'] }} · operated by {{ $b['legal_name'] }} · Questions? {{ $b['phone'] }}</td>
    <td class="right">{{ $doc['number'] }}</td>
</tr></table></div>

<table class="m-head"><tr>
    <td>@if ($logo)<img src="{{ $logo }}" alt="{{ $b['name'] }}" style="height: 34pt">@else<h1>{{ $b['name'] }}</h1>@endif</td>
    <td><div class="m-title">{{ $doc['title'] }}</div><div class="m-meta">{{ $doc['meta'] }}</div></td>
</tr></table>
<div class="m-biz">{{ $b['legal_name'] }} (Rentor) · {{ $b['address'] }} · {{ $b['phone'] }}@if ($b['email']) · {{ $b['email'] }}@endif</div>

<div class="m-hero"><table><tr>
    <td>
        <div class="m-eyebrow">{{ $h['eyebrow'] }}</div>
        <div class="m-hero-title">{{ $h['title'] }}</div>
        <div class="m-hero-sub">{{ $h['sub'] }}</div>
    </td>
    <td style="width: 120pt; text-align: right">
        <table class="m-badge {{ $h['tone'] ?? '' }}" style="width: auto" align="right"><tr><td>{{ strtoupper($h['badge']) }}</td></tr></table>
        <div style="clear: both"></div>
        <div class="m-amount">{{ $h['amount'] }}</div>
    </td>
</tr></table></div>

@foreach ($doc['sections'] as $section)
    @if ($section['type'] === 'pair')
        <table><tr>
            <td style="width: 50%; padding-right: 4pt">@include('pdf.partials.money-section', ['section' => $section['left'], 'tag' => $tag])</td>
            <td style="width: 50%; padding-left: 4pt">@include('pdf.partials.money-section', ['section' => $section['right'], 'tag' => $tag])</td>
        </tr></table>
    @else
        @include('pdf.partials.money-section', ['section' => $section, 'tag' => $tag])
    @endif
@endforeach
</body>
</html>
