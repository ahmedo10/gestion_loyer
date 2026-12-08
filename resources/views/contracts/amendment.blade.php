<!DOCTYPE html>
<html lang="{{ $ar ? 'ar' : 'fr' }}" dir="{{ $ar ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ $businessName }}</title>
    <style>
        @page { size: A4 portrait; margin: 16mm 18mm; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e5e7eb; color: #111827; font: 13px/1.7 "Times New Roman", Times, Georgia, serif; }
        html[dir="rtl"] body { font: 15px/1.9 "Traditional Arabic", "Simplified Arabic", "Amiri", "Noto Naskh Arabic", "Times New Roman", serif; }
        .sheet { max-width: 210mm; min-height: 297mm; margin: 24px auto; background: #fff; padding: 18mm; box-shadow: 0 1px 4px rgba(0, 0, 0, .15); }
        h1 { margin: 0 0 4px; text-align: center; font-size: 19px; text-decoration: underline; text-underline-offset: 4px; }
        .subject { text-align: center; color: #6b7280; margin-bottom: 22px; }
        p { text-align: justify; margin: 0 0 10px; }
        ol { padding-inline-start: 22px; }
        li { margin-bottom: 8px; text-align: justify; }
        .closing { text-align: end; margin-top: 22px; }
        .signatures { display: flex; justify-content: space-between; gap: 40px; margin-top: 26px; }
        .signatures div { flex: 1; min-height: 90px; text-align: center; font-weight: 700; }
        .toolbar { max-width: 210mm; margin: 0 auto; display: flex; justify-content: flex-end; gap: 8px; padding-top: 16px; font: 13px system-ui, Arial, sans-serif; }
        .toolbar a, .toolbar button { background: #1e3a8a; color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
        .toolbar a { background: #fff; color: #1e3a8a; box-shadow: inset 0 0 0 1px #1e3a8a; }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; min-height: 0; box-shadow: none; } .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar">
    <a href="{{ $otherLanguageUrl }}">{{ $ar ? 'Version française' : 'نسخة بالعربية' }}</a>
    <button type="button" onclick="window.print()">{{ $ar ? 'طباعة / حفظ بصيغة PDF' : 'Imprimer / enregistrer en PDF' }}</button>
</div>
<main class="sheet">
    <h1>{{ $title }}</h1>
    <div class="subject">{{ $subject }}</div>
    <p>{{ $parties }}</p>
    <ol>
        @foreach ($clauses as $clause)
            <li>{!! nl2br(e($clause), false) !!}</li>
        @endforeach
    </ol>
    <p class="closing">{{ $closing }}</p>
    <div class="signatures">
        <div>{{ $ownerLabel }}</div>
        <div>{{ $tenantLabel }}</div>
    </div>
</main>
</body>
</html>
