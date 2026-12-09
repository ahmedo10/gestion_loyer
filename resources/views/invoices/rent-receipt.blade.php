@php
    use App\Support\Money;

    $tenant = $invoice->tenant;
    $lease = $invoice->lease;
    $property = $lease?->property;
    $title = $isFullyPaid ? 'Quittance de loyer' : 'Reçu partiel de loyer';
    // Le libellé d'un loyer reprend le nom du bien, déjà indiqué dans le texte de la quittance
    $periodTitle = $invoice->kind === App\Enums\InvoiceKind::Rent ? 'Loyer de '.$invoice->period_label : $invoice->title;
    $number = 'QT-'.str_replace('-', '', $invoice->period).'-'.str_pad((string) $invoice->id, 5, '0', STR_PAD_LEFT);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} {{ $number }} · {{ $tenant->full_name }}</title>
    <style>
        @page { size: A5 portrait; margin: 11mm; }
        :root { --ink: #0f172a; --muted: #64748b; --line: #e2e8f0; --accent: #1e3a8a; --good: #166534; --warn: #a16207; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: var(--ink); font: 12.5px/1.5 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        .sheet { max-width: 148mm; margin: 24px auto; background: #fff; padding: 24px 26px; border-radius: 8px; box-shadow: 0 1px 3px rgba(15, 23, 42, .1); }
        header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 2px solid var(--accent); padding-bottom: 12px; margin-bottom: 14px; }
        .business { font-size: 15px; font-weight: 700; }
        .muted { color: var(--muted); }
        .small { font-size: 11px; }
        .title { text-align: right; }
        .title h1 { margin: 0; font-size: 16px; letter-spacing: .04em; text-transform: uppercase; color: var(--accent); }
        .title .no { font-weight: 700; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; }
        .period { margin: 0 0 12px; padding: 8px 12px; background: #eff6ff; border-radius: 6px; font-weight: 600; }
        .statement { margin: 0 0 14px; text-align: justify; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { padding: 5px 0; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
        th { font-size: 10.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); font-weight: 600; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        tr.total td { font-weight: 800; border-top: 2px solid var(--ink); border-bottom: 0; }
        .paid { color: var(--good); }
        .notice { padding: 8px 12px; border-radius: 6px; font-size: 11.5px; margin-bottom: 12px; }
        .notice.warn { background: #fef9c3; color: var(--warn); }
        .notice.ok { background: #dcfce7; color: var(--good); }
        footer { display: flex; justify-content: space-between; align-items: flex-end; gap: 20px; margin-top: 18px; }
        .signature { width: 50%; border-top: 1px dashed var(--muted); padding-top: 6px; min-height: 64px; text-align: center; color: var(--muted); }
        .toolbar { max-width: 148mm; margin: 0 auto; text-align: right; }
        .toolbar button { margin-top: 16px; background: var(--accent); color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font: inherit; font-weight: 600; cursor: pointer; }
        @media print { body { background: #fff; } .sheet { margin: 0; box-shadow: none; border-radius: 0; padding: 0; } .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Imprimer / enregistrer en PDF</button></div>
<main class="sheet">
    <header>
        <div>
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="" style="width: 48px; height: 48px; object-fit: contain; margin-bottom: 4px">
            @endif
            <div class="business">{{ $legalName }}</div>
            @if ($address)<div class="muted small">{{ $address }}</div>@endif
            <div class="muted small">
                @if ($taxId)MF : {{ $taxId }}@endif
                @if ($taxId && $phone) · @endif
                @if ($phone)Tél. {{ $phone }}@endif
            </div>
        </div>
        <div class="title">
            <h1>{{ $title }}</h1>
            <div class="no">{{ $number }}</div>
            @if ($lease)<div class="muted small">Location {{ $lease->reference }}</div>@endif
        </div>
    </header>

    <div class="period">
        {{ $periodTitle }}
        @if ($from && $until && ! str_contains($periodTitle, $from->format('d/m/Y')))
            <span class="muted">· du {{ $from->format('d/m/Y') }} au {{ $until->format('d/m/Y') }}</span>
        @endif
    </div>

    <p class="statement">
        Le bailleur {{ $legalName }}@if ($managerName), représenté par {{ $managerName }}@endif,
        reconnaît avoir reçu de <strong>{{ $tenant->full_name }}</strong>@if ($tenant->national_id) (CIN {{ $tenant->national_id }})@endif,
        locataire @if ($property) du bien <strong>{{ $property->displayName() }}</strong>@if ($property->fullAddress()), sis {{ $property->fullAddress() }}@endif,@endif
        la somme de <strong>{{ Money::format($invoice->paid_amount) }}</strong> ({{ lcfirst($paidInWords) }})
        {{ $isFullyPaid ? 'en paiement' : 'en paiement partiel' }} du loyer et des charges de la période indiquée ci-dessus.
    </p>

    <table>
        <thead><tr><th>Détail</th><th class="num">Montant</th></tr></thead>
        <tbody>
        @forelse ($invoice->lines as $line)
            <tr><td>{{ $line->label ?: $line->type->getLabel() }}</td><td class="num">{{ Money::format($line->amount) }}</td></tr>
        @empty
            <tr><td>{{ $invoice->kind->getLabel() }}</td><td class="num">{{ Money::format($invoice->amount) }}</td></tr>
        @endforelse
        <tr class="total"><td>Total de la période</td><td class="num">{{ Money::format($invoice->amount) }}</td></tr>
        <tr><td class="paid">Montant reçu</td><td class="num paid">{{ Money::format($invoice->paid_amount) }}</td></tr>
        @unless ($isFullyPaid)
            <tr><td><strong>Reste à payer</strong></td><td class="num"><strong>{{ Money::format($invoice->balance) }}</strong></td></tr>
        @endunless
        </tbody>
    </table>

    @if ($invoice->payments->isNotEmpty())
        <table>
            <thead><tr><th>Reçu</th><th>Date</th><th>Mode</th><th class="num">Affecté</th></tr></thead>
            <tbody>
            @foreach ($invoice->payments as $payment)
                <tr>
                    <td>{{ $payment->receipt_number }}</td>
                    <td>{{ $payment->paid_at->format('d/m/Y') }}</td>
                    <td>{{ $payment->method->getLabel() }}@if ($payment->reference) <span class="muted small">· {{ $payment->reference }}</span>@endif</td>
                    <td class="num">{{ Money::format($payment->pivot->amount) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($isFullyPaid)
        <div class="notice ok">Pour acquit. La présente quittance annule tous les reçus partiels délivrés pour la même période. Elle est délivrée sous réserve de l'encaissement effectif des chèques et virements, et ne libère pas le locataire des sommes dues pour d'autres périodes.</div>
    @else
        <div class="notice warn">Reçu partiel : ne vaut pas quittance. Une quittance de loyer sera délivrée après paiement du solde de {{ Money::format($invoice->balance) }}.</div>
    @endif

    <footer>
        <div class="small muted">Fait à {{ $city ?: '…………' }}, le {{ $issuedOn->format('d/m/Y') }}</div>
        <div class="signature">Le bailleur{{ $managerName ? ' — '.$managerName : '' }}<br>(signature et cachet)</div>
    </footer>
</main>
</body>
</html>
