{{-- Figma "Documents & PDFs" design system for printed documents (US Letter, 1 Figma px = 1 pt). --}}
@php $font = fn (string $file) => resource_path('fonts/pdf/'.$file); @endphp
<style>
    @font-face { font-family: 'Inter'; font-weight: 400; font-style: normal; src: url('{{ $font('inter-400-normal.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: 500; font-style: normal; src: url('{{ $font('inter-500-normal.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: 600; font-style: normal; src: url('{{ $font('inter-600-normal.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Inter'; font-weight: 700; font-style: normal; src: url('{{ $font('inter-700-normal.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Jakarta'; font-weight: 800; font-style: normal; src: url('{{ $font('plus-jakarta-sans-800-normal.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Plex Mono'; font-weight: 500; font-style: normal; src: url('{{ $font('ibm-plex-mono-500-normal.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Plex Mono'; font-weight: 700; font-style: normal; src: url('{{ $font('ibm-plex-mono-700-normal.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Lobster Two'; font-weight: 700; font-style: italic; src: url('{{ $font('lobster-two-700-italic.ttf') }}') format('truetype'); }

    @page { margin: 30pt 36pt 40pt 36pt; }
    * { box-sizing: border-box; }
    body { font-family: 'Inter', 'DejaVu Sans', sans-serif; font-size: 6.8pt; line-height: 1.4; color: #0f1b2d; margin: 0; }
    p { margin: 0; }
    table { width: 100%; border-collapse: collapse; }
    .fields, .charges, .facts, .doc-head, .read, .mini, .thumbs, .cols { table-layout: fixed; }
    td, th { vertical-align: top; padding: 0; text-align: left; }
    .mono { font-family: 'Plex Mono', 'DejaVu Sans Mono', monospace; font-weight: 500; }
    .sym { font-family: 'DejaVu Sans', sans-serif; } /* ✓ ☐ ⅛ and other glyphs outside Inter's Latin set */
    .muted { color: #5b6b7f; }
    .right { text-align: right; }
    .b { font-weight: 700; }
    .page-break { page-break-after: always; }

    /* Accent bar + Doc / Header */
    .accent { position: fixed; top: -30pt; left: -36pt; width: 612pt; height: 5pt; }
    .doc-head td { vertical-align: middle; }
    .brand { font-family: 'Lobster Two', cursive; font-style: italic; font-weight: 700; font-size: 21pt; line-height: 24pt; color: #071c3d; }
    .brand-sub { font-weight: 700; font-size: 6pt; line-height: 8.4pt; letter-spacing: 3.6pt; color: #008fa5; }
    .doc-title { text-transform: uppercase; font-family: 'Jakarta', 'Inter', sans-serif; font-weight: 800; font-size: 15pt; line-height: 21pt; letter-spacing: .45pt; color: #071c3d; text-align: right; }
    .doc-meta { font-weight: 500; font-size: 7pt; line-height: 9.8pt; color: #5b6b7f; text-align: right; }
    .legal { border-top: .75pt solid #dce4ea; margin-top: 6pt; padding-top: 4pt; font-size: 6.4pt; line-height: 9pt; color: #5b6b7f; margin-bottom: 9pt; }

    /* Doc / Footer (fixed, page numbers drawn by dompdf) */
    .footer { position: fixed; bottom: -26pt; left: 0; right: 0; border-top: .75pt solid #dce4ea; padding-top: 6pt; font-size: 5.8pt; line-height: 8.1pt; color: #5b6b7f; }

    /* Key facts strip */
    .facts { background: #071c3d; border-radius: 5pt; margin-bottom: 9pt; }
    .facts td { padding: 6pt 6pt; vertical-align: middle; }
    .facts .p { font-size: 5.6pt; color: #b9d7de; }
    .facts .age { text-transform: uppercase; background: #c2412d; color: #fff; font-weight: 700; font-size: 6.4pt; letter-spacing: .26pt; padding: 3pt 6pt; border-radius: 3pt; }
    .facts .k { text-transform: uppercase; font-weight: 600; font-size: 5.2pt; letter-spacing: .42pt; color: #42c7d5; }
    .facts .v { font-weight: 600; font-size: 7.4pt; line-height: 10.4pt; color: #fff; }

    /* Chips and policy tag */
    .chip { font-weight: 600; font-size: 5.8pt; letter-spacing: .12pt; padding: 2pt 5pt; border-radius: 3pt; }
    .chip-teal { background: #e6f7f9; color: #00707f; }
    .chip-green { background: #e7f6ee; color: #1e8e5a; }
    .chip-amber { background: #fbf3e4; color: #9a6412; }
    .chip-red { background: #fdecea; color: #c2412d; }
    .tag { display: inline-block; background: #f0ebff; color: #6d4bd8; font-weight: 600; font-size: 5.4pt; line-height: 7.6pt; letter-spacing: .1pt; padding: 1.5pt 4pt; border-radius: 3pt; }

    /* Card with numbered head */
    .card { border: .75pt solid #dce4ea; border-radius: 5pt; margin-bottom: 7pt; }
    .card-head { background: #f5f9fb; padding: 4pt 8pt; border-radius: 5pt 5pt 0 0; }
    .hd td { padding: 0; vertical-align: middle; }
    .hd td.card-title, .hd td.term-title { line-height: 9pt; padding-bottom: 1pt; }
    .hd td.hd-no { width: 17pt; }
    .hd td.hd-chip { text-align: right; white-space: nowrap; }
    /* Number badges: a fixed box whose line box equals its height, so the digit sits in the middle. */
    .no, .term-no { width: 12pt; padding: 3pt 0; font-size: 6pt; line-height: 6pt; background: #071c3d; color: #fff; font-weight: 700; text-align: center; }
    .no { border-radius: 6pt; }
    .term-no { border-radius: 2pt; }
    .card-title { font-weight: 700; font-size: 6.4pt; line-height: 12pt; letter-spacing: .38pt; text-transform: uppercase; color: #071c3d; }
    .card-body { padding: 6pt 8pt 6pt; }
    .fields td { padding: 0 8pt 4.5pt 0; }
    .fields tr:last-child td { padding-bottom: 0; }
    .f-l { font-weight: 600; font-size: 5.4pt; line-height: 7.6pt; letter-spacing: .32pt; text-transform: uppercase; color: #5b6b7f; }
    .f-v { font-weight: 500; font-size: 7.2pt; line-height: 9.6pt; color: #0f1b2d; }
    .f-v.soft { font-weight: 400; color: #5b6b7f; }
    .verified { color: #1e8e5a; font-weight: 600; font-size: 6.2pt; }
    .tick { width: 7pt; height: 7pt; vertical-align: -1pt; margin-right: 2pt; }

    /* Fuel gauge */
    .fuel td { width: 15pt; height: 13pt; border: .75pt solid #c9d4dd; border-radius: 3pt; text-align: center; vertical-align: middle; font-weight: 700; font-size: 6.8pt; color: #5b6b7f; }
    .fuel td.on { background: #008fa5; border-color: #008fa5; color: #fff; }
    .fuel td.gap { border: 0; width: 2.5pt; padding: 0; }

    /* Charges table */
    .charges td { padding: 1.9pt 8pt; border-bottom: .75pt solid #dce4ea; font-size: 6.8pt; line-height: 9.5pt; vertical-align: middle; }
    .charges td.amt { width: 78pt; text-align: right; white-space: nowrap; font-family: 'Plex Mono', 'DejaVu Sans Mono', monospace; font-weight: 500; }
    .charges .sub td { background: #f5f9fb; font-weight: 700; }
    .charges .sub td.amt { font-weight: 700; }
    .charges .paid td { color: #1e8e5a; }
    .charges .due td { background: #071c3d; color: #fff; font-weight: 700; font-size: 7.6pt; border-bottom: 0; }
    .charges .due td.amt { font-weight: 700; }
    .charges .last td { border-bottom: 0; color: #5b6b7f; }
    .rates-note { text-transform: uppercase; background: #fbf3e4; color: #9a6412; font-weight: 700; font-size: 5.6pt; letter-spacing: .34pt; padding: 3pt 8pt; }

    /* Notes */
    .note { border-radius: 5pt; padding: 6pt 8pt; }
    .note .t { text-transform: uppercase; font-weight: 700; font-size: 5.6pt; letter-spacing: .34pt; margin-bottom: 2pt; }
    .note .x { font-size: 6.2pt; line-height: 8.6pt; color: #0f1b2d; }
    .note-amber { background: #fdf5e6; } .note-amber .t { color: #9a6412; }
    .note-teal { background: #e6f7f9; } .note-teal .t { color: #00707f; }

    /* Terms */
    .intro { background: #f5f9fb; border: .75pt solid #dce4ea; border-radius: 5pt; padding: 6pt 9pt; font-size: 6.4pt; line-height: 8.8pt; margin-bottom: 8pt; }
    .term { margin-bottom: 9pt; page-break-inside: avoid; }
        .term-title { font-weight: 700; font-size: 6.8pt; line-height: 12pt; letter-spacing: .4pt; text-transform: uppercase; color: #071c3d; }
    .term-text { font-size: 6.4pt; line-height: 8.7pt; color: #0f1b2d; margin-top: 4pt; }
    .term-items { margin-top: 3pt; }
    .item { font-size: 6.4pt; line-height: 8.5pt; padding: .5pt 0 .5pt 16pt; text-indent: -12pt; }
    .item .m { display: inline-block; width: 12pt; text-indent: 0; color: #008fa5; font-weight: 600; }
    .term-strong { font-weight: 700; }
    .read { border-top: .75pt solid #dce4ea; margin-top: 5pt; padding-top: 3pt; }
    .read td { vertical-align: middle; font-size: 5.4pt; color: #5b6b7f; }
    .initials { border: .9pt solid #008fa5; border-radius: 3pt; padding: 1pt 5pt; color: #008fa5; font-family: 'Lobster Two', cursive; font-style: italic; font-weight: 700; font-size: 8pt; }
    .initials.empty { border-style: dashed; border-color: #c9d4dd; color: #c9d4dd; font-family: 'Inter', sans-serif; font-style: normal; font-size: 5.4pt; }

    /* Sign-off */
    .warnbox { border: .9pt solid #c2412d; border-radius: 5pt; background: #fff6f4; margin-bottom: 7pt; }
    .warnbox .h { color: #c2412d; font-weight: 700; font-size: 6.4pt; letter-spacing: .38pt; padding: 4pt 8pt; border-bottom: .75pt solid #f3c9c1; }
    .warnbox ul { margin: 5pt 8pt 4pt 18pt; padding: 0; }
    .warnbox li { font-weight: 600; font-size: 6.4pt; line-height: 8.6pt; margin-bottom: 2pt; color: #0f1b2d; }
    .check { display: inline-block; width: 9pt; height: 9pt; border-radius: 2pt; background: #008fa5; color: #fff; font-size: 6.4pt; line-height: 9pt; text-align: center; }
    .check-img { width: 9pt; height: 9pt; }
    .check.off { background: #fff; border: .75pt solid #c9d4dd; }
    .acks td { font-size: 6.2pt; line-height: 8.2pt; padding-bottom: 2.5pt; }
    .lawbox { border: 1.2pt solid #c2412d; border-radius: 5pt; padding: 7pt 9pt; margin-bottom: 7pt; }
    .lawbox .h { font-family: 'Jakarta', 'Inter', sans-serif; font-weight: 800; font-size: 9pt; color: #c2412d; margin-bottom: 3pt; }
    .lawbox .x { font-weight: 700; font-size: 6.4pt; line-height: 9pt; }
    .auth { background: #071c3d; border-radius: 5pt; padding: 7pt 9pt; color: #fff; margin-bottom: 7pt; }
    .auth .h { color: #42c7d5; font-weight: 700; font-size: 5.4pt; letter-spacing: .4pt; margin-bottom: 2pt; }
    .auth .x { font-weight: 600; font-size: 6.4pt; line-height: 9pt; }
    .before { background: #e6f7f9; border-radius: 5pt; padding: 6pt 10pt 6pt; margin-bottom: 6pt; page-break-inside: avoid; }
    .before .h { color: #00707f; font-weight: 700; font-size: 6.4pt; letter-spacing: .38pt; margin-bottom: 6pt; }
    .before td { padding-right: 10pt; width: 25%; }
    .sigs { background: #f5f9fb; border-radius: 5pt; padding: 6pt 14pt 6pt; margin-bottom: 6pt; page-break-inside: avoid; }
    .sig-line { border-bottom: 1pt solid #071c3d; height: 28pt; }
    .sig-line img { height: 26pt; }
    .sig-x { font-size: 9pt; color: #5b6b7f; }
    .sig-name { font-family: 'Lobster Two', cursive; font-style: italic; font-weight: 700; font-size: 14pt; line-height: 18pt; color: #071c3d; }
    .sig-l { font-weight: 700; font-size: 5.8pt; letter-spacing: .3pt; text-transform: uppercase; color: #071c3d; padding-top: 3pt; }
    .esig { border: .75pt solid #dce4ea; border-radius: 5pt; padding: 5pt 9pt; }
    .esig td { vertical-align: middle; }
    .esig .k { color: #00707f; font-weight: 700; font-size: 5.6pt; letter-spacing: .34pt; width: 76pt; }
    .esig .x { font-family: 'Plex Mono', 'DejaVu Sans Mono', monospace; font-size: 5.4pt; line-height: 7.6pt; color: #5b6b7f; }
    .mini td, .mini th { border: .75pt solid #dce4ea; padding: 3pt 5pt; font-size: 6pt; }
    .mini th { font-weight: 600; font-size: 5.2pt; letter-spacing: .3pt; color: #5b6b7f; text-transform: uppercase; background: #f5f9fb; }

    /* Handover */
    .thumbs td { padding: 0 6pt 6pt 0; width: 25%; font-size: 5.8pt; color: #5b6b7f; }
    .thumbs img { width: 124pt; height: 84pt; border-radius: 3pt; }
    .thumbs .none { height: 84pt; border: .75pt dashed #c9d4dd; border-radius: 3pt; }
    .flag { color: #c2412d; font-weight: 700; }

    .draft { position: fixed; top: 300pt; left: 60pt; font-size: 56pt; font-weight: 700; color: #f1ecff; transform: rotate(-30deg); z-index: -1; }
</style>
