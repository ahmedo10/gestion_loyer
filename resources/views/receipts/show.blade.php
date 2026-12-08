@php
    use App\Support\Money;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reçu {{ $payment->receipt_number }} · {{ $businessName }}</title>
    <style>
        @page { size: A5 portrait; margin: 12mm; }
        :root { --ink: #0f172a; --muted: #64748b; --line: #e2e8f0; --accent: #2563eb; --danger: #b91c1c; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: var(--ink); font: 13px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        .sheet { position: relative; max-width: 148mm; margin: 24px auto; background: #fff; padding: 28px 30px; border-radius: 8px; box-shadow: 0 1px 3px rgba(15, 23, 42, .1); overflow: hidden; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid var(--accent); padding-bottom: 14px; margin-bottom: 18px; }
        .business { font-size: 17px; font-weight: 700; }
        .title { text-align: right; }
        .title h1 { margin: 0; font-size: 18px; letter-spacing: .04em; text-transform: uppercase; color: var(--accent); }
        .title .no { font-weight: 700; font-size: 15px; }
        .muted { color: var(--muted); }
        dl { display: grid; grid-template-columns: 120px 1fr; gap: 6px 12px; margin: 0 0 18px; }
        dt { color: var(--muted); }
        dd { margin: 0; font-weight: 600; }
        .amount { background: #eff6ff; border-radius: 8px; padding: 14px 16px; margin-bottom: 18px; }
        .amount .figure { font-size: 24px; font-weight: 800; }
        .amount .words { color: var(--muted); font-style: italic; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { padding: 6px 0; border-bottom: 1px solid var(--line); text-align: left; }
        th { font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); font-weight: 600; }
        td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; }
        footer { display: flex; justify-content: space-between; margin-top: 26px; font-size: 12px; }
        .signature { width: 45%; border-top: 1px dashed var(--muted); padding-top: 6px; text-align: center; color: var(--muted); }
        .stamp { position: absolute; top: 42%; left: 50%; transform: translate(-50%, -50%) rotate(-18deg); border: 4px solid var(--danger); color: var(--danger); font-size: 34px; font-weight: 800; padding: 6px 22px; opacity: .25; letter-spacing: .1em; }
        .toolbar { max-width: 148mm; margin: 0 auto; text-align: right; }
        .toolbar button { margin-top: 16px; background: var(--accent); color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font: inherit; font-weight: 600; cursor: pointer; }
        @media print { body { background: #fff; } .sheet { margin: 0; box-shadow: none; border-radius: 0; padding: 0; } .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Imprimer / enregistrer en PDF</button></div>
<main class="sheet">
    @if ($payment->isCancelled())
        <div class="stamp">ANNULÉ</div>
    @endif

    <header>
        <div>
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="" style="width: 52px; height: 52px; object-fit: contain; margin-bottom: 6px">
            @endif
            <div class="business">{{ $businessName }}</div>
            <div class="muted">Reçu de paiement</div>
        </div>
        <div class="title">
            <h1>Reçu</h1>
            <div class="no">{{ $payment->receipt_number }}</div>
            <div class="muted">{{ $payment->paid_at->format('d/m/Y à H:i') }}</div>
        </div>
    </header>

    <dl>
        <dt>Reçu de</dt>
        <dd>{{ $payment->tenant->full_name }}</dd>
        @if ($payment->tenant->phone)
            <dt>Téléphone</dt>
            <dd>{{ $payment->tenant->phone }}</dd>
        @endif
        <dt>Mode de paiement</dt>
        <dd>{{ $payment->method->getLabel() }}@if ($payment->reference) · {{ $payment->reference }}@endif</dd>
    </dl>

    <div class="amount">
        <div class="figure">{{ Money::format($payment->amount) }}</div>
        <div class="words">{{ $amountInWords }}</div>
    </div>

    @if ($payment->invoices->isNotEmpty())
        <table>
            <thead><tr><th>Loyer réglé</th><th class="num">Montant affecté</th></tr></thead>
            <tbody>
            @foreach ($payment->invoices as $invoice)
                <tr><td>{{ $invoice->title }}</td><td class="num">{{ Money::format($invoice->pivot->amount) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($payment->isCancelled())
        <p><strong>Paiement annulé</strong> le {{ $payment->cancelled_at->format('d/m/Y') }} : {{ $payment->cancel_reason }}</p>
    @elseif ((float) $balanceAfter > 0)
        <p class="muted">Reste dû à ce jour : <strong>{{ Money::format($balanceAfter) }}</strong></p>
    @elseif ((float) $balanceAfter < 0)
        <p class="muted">Avance disponible : <strong>{{ Money::format(-(float) $balanceAfter) }}</strong></p>
    @else
        <p class="muted">Compte à jour.</p>
    @endif

    @if ($payment->notes)
        <p class="muted">{{ $payment->notes }}</p>
    @endif

    <footer>
        <div class="signature">Le payeur</div>
        <div class="signature">Pour {{ $businessName }}{{ $payment->receiver ? ' — '.$payment->receiver->name : '' }}</div>
    </footer>
</main>
</body>
</html>
