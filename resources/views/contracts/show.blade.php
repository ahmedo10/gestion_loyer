<!DOCTYPE html>
<html lang="{{ $contract['language'] }}" dir="{{ $contract['direction'] }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $contract['title'] }} {{ $contract['number'] }} · {{ $businessName }}</title>
    <style>
        @page { size: A4 portrait; margin: 16mm 18mm; }
        :root { --ink: #111827; --muted: #6b7280; --line: #d1d5db; --accent: #1e3a8a; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e5e7eb; color: var(--ink); font: 12.5px/1.6 "Times New Roman", Times, Georgia, serif; }
        html[dir="rtl"] body { font: 14.5px/1.9 "Traditional Arabic", "Simplified Arabic", "Amiri", "Noto Naskh Arabic", "Times New Roman", serif; }
        .sheet { max-width: 210mm; min-height: 297mm; margin: 24px auto; background: #fff; padding: 18mm; box-shadow: 0 1px 4px rgba(0, 0, 0, .15); }
        header { display: flex; align-items: center; gap: 18px; margin-bottom: 18px; }
        header img { width: 92px; height: 92px; object-fit: contain; }
        header .heading { flex: 1; text-align: center; }
        h1 { margin: 0; font-size: 21px; letter-spacing: .02em; text-transform: uppercase; text-decoration: underline; text-underline-offset: 4px; }
        html[dir="rtl"] h1 { font-size: 26px; letter-spacing: 0; }
        .number { margin-top: 4px; color: var(--muted); font-size: 12px; }
        h2 { margin: 18px 0 6px; font-size: 13.5px; text-transform: uppercase; }
        html[dir="rtl"] h2 { font-size: 16px; }
        .parties p, .article p { margin: 0; text-align: justify; }
        .preamble { margin: 16px 0 4px; text-align: center; font-weight: 700; text-transform: uppercase; }
        .article { break-inside: avoid; }
        .article h3 { margin: 12px 0 2px; font-size: 13px; text-transform: uppercase; }
        html[dir="rtl"] .article h3 { font-size: 15.5px; }
        .blank { color: var(--muted); letter-spacing: .1em; }
        .closing { margin-top: 20px; text-align: end; }
        .signatures { display: flex; justify-content: space-between; gap: 40px; margin-top: 22px; break-inside: avoid; }
        .signatures div { flex: 1; min-height: 90px; text-align: center; font-weight: 700; }
        .signatures small { display: block; font-weight: 400; color: var(--muted); }
        footer { margin-top: 28px; padding-top: 8px; border-top: 1px solid var(--line); text-align: center; color: var(--muted); font: 10.5px/1.5 system-ui, Arial, sans-serif; }
        .toolbar { max-width: 210mm; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; gap: 12px; padding-top: 16px; font: 13px system-ui, Arial, sans-serif; }
        .toolbar .note { color: #92400e; background: #fef3c7; border-radius: 6px; padding: 6px 10px; }
        .toolbar .actions { margin-inline-start: auto; display: flex; gap: 8px; }
        .toolbar a, .toolbar button { background: var(--accent); color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .toolbar a { background: #fff; color: var(--accent); box-shadow: inset 0 0 0 1px var(--accent); }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; min-height: 0; box-shadow: none; } .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar">
    @if ($note)
        <span class="note">{{ $note }}</span>
    @endif
    <div class="actions">
        @if ($otherLanguageUrl)
            <a href="{{ $otherLanguageUrl }}">{{ $contract['labels']['other_language'] }}</a>
        @endif
        <button type="button" onclick="window.print()">{{ $contract['labels']['print'] }}</button>
    </div>
</div>
<main class="sheet">
    <header>
        @if ($contract['show_logo'] && $logoUrl)
            <img src="{{ $logoUrl }}" alt="Logo {{ $businessName }}">
        @endif
        <div class="heading">
            <h1>{{ $contract['title'] }}</h1>
            <div class="number">{{ $contract['labels']['number'] }} {{ $contract['number'] }}</div>
        </div>
    </header>

    <section class="parties">
        <h2>{{ $contract['labels']['parties'] }}</h2>
        <p>{{ $contract['parties'] }}</p>
    </section>

    @if (filled((string) $contract['preamble']))
        <p class="preamble">{{ $contract['preamble'] }}</p>
    @endif

    @foreach ($contract['articles'] as $index => $article)
        <section class="article">
            <h3>{{ $index === 0 ? $contract['labels']['first_article'] : str_replace(':n', (string) ($index + 1), $contract['labels']['article']) }}{{ filled($article['title']) ? ' : '.$article['title'] : '' }}</h3>
            <p>{{ $article['body'] }}</p>
        </section>
    @endforeach

    @if (filled((string) $contract['closing']))
        <p class="closing">{{ $contract['closing'] }}</p>
    @endif

    <div class="signatures">
        <div>{{ $contract['owner_label'] }}<small>{{ $contract['labels']['owner_signature'] }}</small></div>
        <div>{{ $contract['tenant_label'] }}<small>{{ $contract['labels']['tenant_signature'] }}</small></div>
        @if ($contract['guarantor_label'])
            <div>{{ $contract['guarantor_label'] }}<small>{{ $contract['labels']['guarantor_signature'] }}</small></div>
        @endif
    </div>

    <footer>{{ filled((string) $contract['footer']) ? $contract['footer'] : $footer }}</footer>
</main>
</body>
</html>
