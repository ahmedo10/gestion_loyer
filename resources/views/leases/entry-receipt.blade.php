@php
    use App\Enums\InvoiceKind;
    use App\Enums\InvoiceStatus;
    use App\Support\Money;

    $tenant = $lease->tenant;
    $property = $lease->property;
    $number = 'RE-'.str_pad((string) $lease->id, 5, '0', STR_PAD_LEFT);
    $firstTitle = $firstInvoice === null ? null
        : ($firstInvoice->kind === InvoiceKind::Rent ? 'Premier loyer · '.$firstInvoice->period_label : $firstInvoice->title);
    $firstIsPaid = $firstInvoice?->status === InvoiceStatus::Paid;
    $firstLabel = $firstInvoice?->kind === InvoiceKind::Booking ? 'du prix du séjour' : 'du premier loyer';
    $hasDeposit = Money::toMillimes($lease->deposit) > 0;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reçu d'entrée {{ $number }} · {{ $tenant->full_name }}</title>
    <style>
        @page { size: A5 portrait; margin: 10mm; }
        :root { --ink: #0f172a; --muted: #64748b; --line: #e2e8f0; --accent: #1e3a8a; --good: #166534; --warn: #a16207; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: var(--ink); font: 12px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        .sheet { max-width: 148mm; margin: 24px auto; background: #fff; padding: 22px 24px; border-radius: 8px; box-shadow: 0 1px 3px rgba(15, 23, 42, .1); }
        header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 2px solid var(--accent); padding-bottom: 10px; margin-bottom: 12px; }
        .business { font-size: 15px; font-weight: 700; }
        .muted { color: var(--muted); }
        .small { font-size: 10.5px; }
        .title { text-align: right; }
        .title h1 { margin: 0; font-size: 16px; letter-spacing: .04em; text-transform: uppercase; color: var(--accent); }
        .title .no { font-weight: 700; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; }
        .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px; }
        .box { border: 1px solid var(--line); border-radius: 6px; padding: 6px 10px; }
        .box h3 { margin: 0 0 2px; font-size: 9.5px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
        .box .name { font-weight: 700; }
        .terms { display: grid; grid-template-columns: repeat(3, 1fr); gap: 6px; margin-bottom: 10px; padding: 7px 10px; background: #eff6ff; border-radius: 6px; }
        .terms dt { font-size: 9.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
        .terms dd { margin: 0; font-weight: 600; }
        h2 { font-size: 11px; text-transform: uppercase; letter-spacing: .06em; color: var(--accent); margin: 12px 0 4px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 0; border-bottom: 1px solid var(--line); text-align: left; vertical-align: top; }
        th { font-size: 9.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); font-weight: 600; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        tr.total td { font-weight: 800; border-top: 2px solid var(--ink); border-bottom: 0; }
        .good { color: var(--good); } .warn { color: var(--warn); }
        .statement { margin: 10px 0; text-align: justify; }
        .keys td { height: 22px; }
        .keys td:first-child { width: 48%; color: var(--muted); }
        footer { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-top: 16px; }
        .signature { border-top: 1px dashed var(--muted); padding-top: 5px; min-height: 58px; text-align: center; color: var(--muted); font-size: 11px; }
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
                <img src="{{ $logoUrl }}" alt="" style="width: 44px; height: 44px; object-fit: contain; margin-bottom: 4px">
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
            <h1>Reçu d'entrée</h1>
            <div class="no">{{ $number }}</div>
            <div class="muted small">Location {{ $lease->reference }}@if ($lease->latestContract) · Contrat {{ $lease->latestContract->number }}@endif</div>
        </div>
    </header>

    <section class="parties">
        <div class="box">
            <h3>Locataire</h3>
            <div class="name">{{ $tenant->full_name }}</div>
            @if ($tenant->national_id)<div class="small">CIN / passeport : {{ $tenant->national_id }}</div>@endif
            @if ($tenant->phone)<div class="small">Tél. {{ $tenant->phone }}</div>@endif
        </div>
        <div class="box">
            <h3>Bien loué</h3>
            <div class="name">{{ $property->displayName() }}</div>
            @if ($property->fullAddress())<div class="small muted">{{ $property->fullAddress() }}</div>@endif
        </div>
    </section>

    <dl class="terms">
        <div><dt>Entrée</dt><dd>{{ $lease->start_date->format('d/m/Y') }}</dd></div>
        <div><dt>Fin prévue</dt><dd>{{ $lease->planned_end_date?->format('d/m/Y') ?? 'Sans fin prévue' }}</dd></div>
        <div><dt>{{ $lease->kind->rateLabel() }}</dt><dd>{{ Money::format($lease->rent_amount) }}</dd></div>
    </dl>

    <h2>Sommes reçues à l'entrée</h2>
    <table>
        <thead><tr><th>Objet</th><th class="num">Dû</th><th class="num">Reçu</th></tr></thead>
        <tbody>
        @if ($hasDeposit)
        <tr>
            <td>Caution (dépôt de garantie)</td>
            <td class="num">{{ Money::format($lease->deposit) }}</td>
            <td class="num good">{{ Money::format($lease->deposit) }}</td>
        </tr>
        @endif
        @if ($firstInvoice)
            <tr>
                <td>{{ $firstTitle }}
                    @if ($firstInvoice->lines->count() > 1)
                        <div class="muted small">{{ $firstInvoice->lines->map(fn ($line) => ($line->label ?: $line->type->getLabel()).' '.Money::format($line->amount))->join(' · ') }}</div>
                    @endif
                </td>
                <td class="num">{{ Money::format($firstInvoice->amount) }}</td>
                <td class="num {{ $firstIsPaid ? 'good' : 'warn' }}">{{ Money::format($firstInvoice->paid_amount) }}</td>
            </tr>
        @endif
        <tr class="total"><td>Total reçu</td><td></td><td class="num">{{ Money::format($received) }}</td></tr>
        </tbody>
    </table>

    @if ($firstInvoice && $firstInvoice->payments->isNotEmpty())
        <p class="muted small" style="margin: 4px 0 0">
            Reçu(s) de paiement :
            {{ $firstInvoice->payments->map(fn ($payment) => $payment->receipt_number.' du '.$payment->paid_at->format('d/m/Y').' ('.$payment->method->getLabel().')')->join(', ') }}
        </p>
    @endif

    <p class="statement">
        Le bailleur reconnaît avoir reçu de <strong>{{ $tenant->full_name }}</strong> la somme de
        <strong>{{ Money::format($received) }}</strong> ({{ lcfirst($receivedInWords) }}),
        au titre {{ collect([$hasDeposit ? 'de la caution' : null, $firstInvoice && (float) $firstInvoice->paid_amount > 0 ? $firstLabel : null])->filter()->join(' et ') ?: 'de l\'entrée dans les lieux' }} de la location du bien désigné ci-dessus.
        @if ($hasDeposit)La caution ne produit pas d'intérêts et sera restituée en fin de location, déduction faite des sommes dues et des frais de remise en état.@endif
        @if ($firstInvoice && ! $firstIsPaid)
            <span class="warn">Reste à payer {{ $firstLabel === 'du premier loyer' ? 'sur le premier loyer' : 'sur le prix du séjour' }} : {{ Money::format($firstInvoice->balance) }}.</span>
        @endif
    </p>

    <h2>Remise des clés et état d'entrée</h2>
    <table class="keys">
        <tr><td>Nombre de clés remises</td><td></td></tr>
        <tr><td>Index compteur électricité (STEG)</td><td></td></tr>
        <tr><td>Index compteur eau (SONEDE)</td><td></td></tr>
        <tr><td>Observations</td><td></td></tr>
    </table>

    <p class="muted small">Fait à {{ $city ?: '…………' }}, le {{ $issuedOn->format('d/m/Y') }}, en deux exemplaires.</p>

    <footer>
        <div class="signature">Le locataire<br>« Lu et approuvé »</div>
        <div class="signature">Le bailleur{{ $managerName ? ' — '.$managerName : '' }}<br>(signature et cachet)</div>
    </footer>
</main>
</body>
</html>
