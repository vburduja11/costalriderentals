@php /** Figma 233:1869 email templates. @var array<string, mixed> $m @var array<string, string|null> $business */ @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light">
<title>{{ $m['subject'] }}</title>
</head>
<body style="margin:0;padding:0;background:#eef2f6;font-family:-apple-system,'Segoe UI',Helvetica,Arial,sans-serif;color:#0b1b33;">
<div style="display:none;max-height:0;overflow:hidden;">{{ $m['preheader'] }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f6;">
<tr><td align="center" style="padding:24px 12px;">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;">
    <tr><td style="background:#0b1f3f;padding:22px 28px;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
            <td><img src="{{ asset('images/site/logo-email-light.png') }}" alt="{{ $business['name'] }}" width="120" style="display:block;border:0;"></td>
            <td align="right" style="font-family:Menlo,Consolas,monospace;font-size:13px;color:#5fd3e0;">#{{ $m['number'] }}</td>
        </tr></table>
    </td></tr>
    <tr><td style="padding:28px 28px 8px;">
        <p style="margin:0 0 8px;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#00798a;">{{ $m['eyebrow'] }}</p>
        <h1 style="margin:0 0 10px;font-size:26px;line-height:1.25;color:#0b1b33;">{{ $m['title'] }}</h1>
        @if ($m['intro'])<p style="margin:0 0 18px;font-size:16px;line-height:1.5;color:#4a5a70;">{{ $m['intro'] }}</p>@endif

        @if ($m['rows'])
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f7fa;border-radius:10px;margin:0 0 18px;">
            @foreach ($m['rows'] as $row)
            <tr>
                <td style="padding:11px 14px;font-size:15px;color:#4a5a70;{{ $loop->last ? '' : 'border-bottom:1px solid #e3eaf1;' }}">{{ $row[0] }}</td>
                <td align="right" style="padding:11px 14px;font-size:15px;font-weight:600;color:{{ ($row[3] ?? '') === 'green' ? '#13795b' : '#0b1b33' }};{{ $loop->last ? '' : 'border-bottom:1px solid #e3eaf1;' }}">
                    @if ($row[2] ?? null)<span style="display:inline-block;margin-right:6px;padding:1px 6px;border:1px dashed #7c3aed;border-radius:4px;background:#f3eefe;color:#6d28d9;font-size:11px;font-weight:700;">{{ $row[2] }}</span>@endif{{ $row[1] }}
                </td>
            </tr>
            @endforeach
        </table>
        @endif

        @if ($m['note'])<p style="margin:0 0 18px;padding:12px 14px;border-radius:10px;background:#e6f6f8;color:#00606e;font-size:15px;line-height:1.5;">{{ $m['note'] }}</p>@endif

        @if ($m['bullets'])
            @if ($m['bulletsTitle'])<p style="margin:0 0 6px;font-size:16px;font-weight:700;">{{ $m['bulletsTitle'] }}</p>@endif
            @foreach ($m['bullets'] as $b)<p style="margin:0 0 6px;font-size:15px;"><span style="color:#00798a;">✓</span>&nbsp; {{ $b }}</p>@endforeach
            <div style="height:12px;"></div>
        @endif

        @if ($m['button'])
        <table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 20px;"><tr>
            <td style="background:#00798a;border-radius:8px;"><a href="{{ $m['button'][1] }}" style="display:inline-block;padding:13px 22px;color:#ffffff;font-size:15px;font-weight:700;text-decoration:none;">{{ $m['button'][0] }}</a></td>
            @if ($m['aside'])<td style="padding-left:14px;font-size:14px;color:#4a5a70;">{{ $m['aside'] }}</td>@endif
        </tr></table>
        @endif

        @if ($m['closing'])<p style="overflow-wrap:anywhere;word-break:break-word;margin:0 0 18px;font-size:15px;line-height:1.5;color:#4a5a70;">{{ $m['closing'] }}</p>@endif

        @if (array_filter($m['documents']))
            <p style="margin:0 0 8px;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#4a5a70;">Attached</p>
            <p style="margin:0 0 20px;">@foreach (array_filter($m['documents']) as $d)<span style="display:inline-block;margin:0 6px 6px 0;padding:6px 10px;border:1px solid #dde6ef;border-radius:8px;font-size:13px;"><span style="color:#c2410c;font-size:10px;font-weight:700;">PDF</span>&nbsp; {{ $d->filename() }}</span>@endforeach</p>
        @endif
    </td></tr>
    <tr><td style="background:#f4f7fa;padding:18px 28px;font-size:12px;line-height:1.6;color:#6b7a8f;">
        {{ $business['name'] }} is operated by {{ $business['legal_name'] }} · {{ $business['address'] }} · {{ $business['phone'] }}<br>
        You get this email because you booked with us. It was sent from our own mail server; reply to reach a real person.
    </td></tr>
</table>
</td></tr>
</table>
</body>
</html>
