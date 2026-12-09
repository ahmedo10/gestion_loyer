@php
    use App\Enums\InvoiceKind;
    use App\Enums\LeaseKind;
    use App\Models\Invoice;
    use App\Support\Money;

    /** @var array<string, mixed> $statement */
    $lease = $statement['lease'];
    $tenant = $lease->tenant;
    $property = $lease->property;
    $isFinal = $statement['is_final'];
    $balance = (float) $statement['balance'];
    $settlement = $statement['settlement'] !== null ? (float) $statement['settlement'] : null;
    $finalAmount = $settlement ?? $balance;
    // Un loyer porte le nom du bien en libellé : la période suffit sur cette fiche, consacrée à un seul bien
    $invoiceTitle = fn (Invoice $invoice): string => $invoice->kind === InvoiceKind::Rent ? $invoice->period_label : $invoice->title;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Fiche de sortie {{ $lease->reference }} · {{ $tenant->full_name }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm 12mm 16mm; @bottom-right { content: "Page " counter(page) " / " counter(pages); font-size: 9px; color: #64748b; } }
        :root { --ink: #0f172a; --muted: #64748b; --line: #cbd5e1; --soft: #f1f5f9; --accent: #1e3a8a; --good: #166534; --bad: #b91c1c; --warn: #a16207; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #e2e8f0; color: var(--ink); font: 11.5px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; }
        .sheet { max-width: 210mm; margin: 24px auto; background: #fff; padding: 22px 26px; box-shadow: 0 1px 3px rgba(15, 23, 42, .12); }
        header { display: flex; justify-content: space-between; gap: 24px; border-bottom: 2px solid var(--accent); padding-bottom: 12px; }
        .identity { display: flex; gap: 12px; }
        .identity img { width: 54px; height: 54px; object-fit: contain; }
        .legal { font-size: 15px; font-weight: 700; }
        .muted { color: var(--muted); }
        .title { text-align: right; }
        .title h1 { margin: 0; font-size: 18px; text-transform: uppercase; letter-spacing: .05em; color: var(--accent); }
        .badge { display: inline-block; margin-top: 4px; padding: 1px 8px; border-radius: 999px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; }
        .badge.final { background: #dcfce7; color: var(--good); }
        .badge.draft { background: #fef9c3; color: var(--warn); }
        h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .06em; color: var(--accent); margin: 18px 0 6px; }
        .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; margin-top: 14px; }
        .box { border: 1px solid var(--line); border-radius: 6px; padding: 8px 12px; }
        .box h3 { margin: 0 0 4px; font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: var(--muted); }
        .box .name { font-size: 13px; font-weight: 700; }
        .meta { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 14px 0 0; padding: 10px 12px; background: var(--soft); border-radius: 6px; }
        .meta dt { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
        .meta dd { margin: 0; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 6px; border: 1px solid var(--line); vertical-align: top; }
        thead th { background: var(--soft); font-size: 10px; text-transform: uppercase; letter-spacing: .04em; text-align: left; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        tfoot td { background: var(--soft); font-weight: 700; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .mono { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 10.5px; white-space: nowrap; }
        .good { color: var(--good); } .bad { color: var(--bad); } .warn { color: var(--warn); }
        .grid { display: grid; grid-template-columns: 1.1fr 1fr; gap: 18px; }
        .summary td:first-child { width: 62%; }
        .summary tr.total td { font-weight: 800; font-size: 12.5px; border-top: 2px solid var(--ink); }
        .stop { margin: 16px 0 0; padding: 10px 12px; border: 1px solid var(--ink); }
        .checklist td { height: 26px; }
        .checklist td:first-child { width: 34%; font-weight: 600; }
        .signatures { display: grid; grid-template-columns: 1fr 1fr; gap: 28px; margin-top: 26px; page-break-inside: avoid; }
        .signatures div { border-top: 1px dashed var(--muted); padding-top: 6px; min-height: 80px; text-align: center; color: var(--muted); }
        .empty { text-align: center; color: var(--muted); padding: 14px; }
        .toolbar { max-width: 210mm; margin: 0 auto; text-align: right; }
        .toolbar button { margin-top: 16px; background: var(--accent); color: #fff; border: 0; border-radius: 6px; padding: 8px 16px; font: inherit; font-weight: 600; cursor: pointer; }
        footer { margin-top: 18px; font-size: 9.5px; color: var(--muted); display: flex; justify-content: space-between; }
        @media print { body { background: #fff; } .sheet { margin: 0; padding: 0; box-shadow: none; max-width: none; } .toolbar { display: none; } }
    </style>
</head>
<body>
<div class="toolbar"><button type="button" onclick="window.print()">Imprimer / enregistrer en PDF</button></div>
<main class="sheet">
    <header>
        <div class="identity">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="">
            @endif
            <div>
                <div class="legal">{{ $legalName }}</div>
                @if ($legalName !== $businessName)<div>{{ $businessName }}</div>@endif
                @if ($address)<div class="muted">{{ $address }}</div>@endif
                <div class="muted">
                    @if ($taxId)MF : {{ $taxId }}@endif
                    @if ($taxId && $phone) · @endif
                    @if ($phone)Tél. {{ $phone }}@endif
                </div>
            </div>
        </div>
        <div class="title">
            <h1>Fiche de sortie</h1>
            <div><strong>Location {{ $lease->reference }}</strong>@if ($lease->latestContract) · Contrat {{ $lease->latestContract->number }}@endif</div>
            <span class="badge {{ $isFinal ? 'final' : 'draft' }}">{{ $isFinal ? 'Sortie effectuée' : 'Provisoire · location en cours' }}</span>
        </div>
    </header>

    <section class="parties">
        <div class="box">
            <h3>Locataire sortant</h3>
            <div class="name">{{ $tenant->full_name }}</div>
            @if ($tenant->national_id)<div>CIN / passeport : {{ $tenant->national_id }}</div>@endif
            @if ($tenant->phone)<div>Tél. {{ $tenant->phone }}@if ($tenant->phone_alt) · {{ $tenant->phone_alt }}@endif</div>@endif
            @if ($tenant->email)<div class="muted">{{ $tenant->email }}</div>@endif
            @if ($tenant->guarantor_name)<div class="muted">Caution solidaire : {{ $tenant->guarantor_name }}@if ($tenant->guarantor_phone) · {{ $tenant->guarantor_phone }}@endif</div>@endif
        </div>
        <div class="box">
            <h3>Bien restitué</h3>
            <div class="name">{{ $property->displayName() }}</div>
            @if ($property->building)<div>{{ $property->building->name }}</div>@endif
            @if ($property->fullAddress())<div class="muted">{{ $property->fullAddress() }}</div>@endif
            <div class="muted">{{ $lease->kind->getLabel() }} · {{ Money::format($lease->rent_amount) }} {{ $lease->kind->rateUnit() }}</div>
        </div>
    </section>

    <dl class="meta">
        <div><dt>Entrée</dt><dd>{{ $lease->start_date->format('d/m/Y') }}</dd></div>
        <div><dt>Fin prévue</dt><dd>{{ $lease->planned_end_date?->format('d/m/Y') ?? 'Sans fin prévue' }}</dd></div>
        <div><dt>Sortie effective</dt><dd>{{ $lease->end_date?->format('d/m/Y') ?? '____ / ____ / ________' }}</dd></div>
        <div><dt>Durée d'occupation</dt><dd>
            @php
                $until = $lease->end_date ?? today();
                $months = (int) $lease->start_date->diffInMonths($until);
                $days = (int) $lease->start_date->copy()->addMonths($months)->diffInDays($until);
                $duration = $lease->kind === LeaseKind::ShortTerm
                    ? $lease->billableDays().' jour(s)'
                    : (trim(($months > 0 ? $months.' mois ' : '').($days > 0 ? $days.' j' : '')) ?: '0 j');
            @endphp
            {{ $duration }}
        </dd></div>
    </dl>

    <h2>Historique de facturation</h2>
    <table>
        <thead>
        <tr>
            <th>Période / objet</th>
            <th style="width: 12%">Échéance</th>
            <th class="num" style="width: 13%">Montant</th>
            <th class="num" style="width: 13%">Réglé</th>
            <th class="num" style="width: 13%">Reste</th>
            <th style="width: 15%">Statut</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($statement['invoices'] as $invoice)
            <tr>
                <td>{{ $invoiceTitle($invoice) }}</td>
                <td class="mono">{{ $invoice->due_date->format('d/m/Y') }}</td>
                <td class="num">{{ Money::number($invoice->amount) }}</td>
                <td class="num good">{{ Money::number($invoice->paid_amount) }}</td>
                <td class="num {{ (float) $invoice->balance > 0 ? 'bad' : '' }}">{{ Money::number($invoice->balance) }}</td>
                <td class="{{ $invoice->isOverdue() ? 'bad' : '' }}">{{ $invoice->status->getLabel() }}{{ $invoice->isOverdue() ? ' · en retard' : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">Aucune facture pour cette location.</td></tr>
        @endforelse
        </tbody>
        <tfoot>
        <tr>
            <td colspan="2">Totaux ({{ $statement['invoices']->count() }} facture{{ $statement['invoices']->count() > 1 ? 's' : '' }})</td>
            <td class="num">{{ Money::number($statement['invoiced']) }}</td>
            <td class="num good">{{ Money::number($statement['paid']) }}</td>
            <td class="num {{ $balance > 0 ? 'bad' : '' }}">{{ Money::number($statement['balance']) }}</td>
            <td></td>
        </tr>
        </tfoot>
    </table>

    <h2>Historique des paiements</h2>
    <table>
        <thead>
        <tr>
            <th style="width: 12%">N° reçu</th>
            <th style="width: 15%">Date</th>
            <th style="width: 13%">Mode</th>
            <th>Factures réglées</th>
            <th class="num" style="width: 13%">Affecté</th>
            <th class="num" style="width: 13%">Montant du reçu</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($statement['payments'] as $row)
            @php($payment = $row['payment'])
            <tr>
                <td class="mono">{{ $payment->receipt_number }}</td>
                <td class="mono">{{ $payment->paid_at->format('d/m/Y H:i') }}</td>
                <td>{{ $payment->method->getLabel() }}@if ($payment->reference)<div class="muted">{{ $payment->reference }}</div>@endif</td>
                <td>{{ $payment->invoices->map($invoiceTitle)->join(', ') }}</td>
                <td class="num good">{{ Money::number($row['allocated']) }}</td>
                <td class="num muted">{{ Money::number($payment->amount) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="empty">Aucun paiement enregistré pour cette location.</td></tr>
        @endforelse
        </tbody>
        <tfoot>
        <tr>
            <td colspan="4">Total encaissé sur cette location ({{ $statement['payments']->count() }} reçu{{ $statement['payments']->count() > 1 ? 's' : '' }})</td>
            <td class="num good">{{ Money::number($statement['paid']) }}</td>
            <td></td>
        </tr>
        </tfoot>
    </table>

    <div class="grid">
        <div>
            <h2>Bilan financier</h2>
            <table class="summary">
                <tr><td>Total facturé</td><td class="num">{{ Money::format($statement['invoiced']) }}</td></tr>
                <tr><td>Total réglé</td><td class="num good">− {{ Money::format($statement['paid']) }}</td></tr>
                <tr class="total"><td>Reste à payer sur les factures</td><td class="num {{ $balance > 0 ? 'bad' : 'good' }}">{{ Money::format($statement['balance']) }}</td></tr>
                @if ($statement['overdue_count'] > 0)
                    <tr><td colspan="2" class="bad">Dont {{ $statement['overdue_count'] }} facture{{ $statement['overdue_count'] > 1 ? 's' : '' }} en retard.</td></tr>
                @endif
            </table>
        </div>
        <div>
            <h2>Caution (dépôt de garantie)</h2>
            <table class="summary">
                <tr><td>Caution versée à l'entrée</td><td class="num">{{ Money::format($statement['deposit']) }}</td></tr>
                @if ($statement['deposit_returned'] !== null)
                    <tr><td>Caution restituée</td><td class="num">{{ Money::format($statement['deposit_returned']) }}</td></tr>
                    <tr class="total"><td>Caution retenue</td><td class="num {{ (float) $statement['deposit_retained'] > 0 ? 'warn' : '' }}">{{ Money::format($statement['deposit_retained']) }}</td></tr>
                @else
                    <tr><td>Caution restituée</td><td class="num">______________</td></tr>
                    <tr><td>Caution retenue / motif</td><td class="num">______________</td></tr>
                @endif
            </table>
        </div>
    </div>

    <p class="stop">
        @if ($settlement === null)
            À la date du {{ now()->format('d/m/Y') }}, le locataire reste redevable de la somme de
            <strong>{{ $settlementInWords }}</strong> ({{ Money::format($statement['balance']) }}) au titre des factures de cette location, avant restitution de la caution.
        @elseif ($finalAmount > 0)
            Après imputation de la caution retenue, le locataire reste redevable de la somme de
            <strong>{{ $settlementInWords }}</strong> ({{ Money::format($finalAmount) }}).
        @elseif ($finalAmount < 0)
            Toutes les factures sont réglées après imputation de la caution ; la retenue excède les impayés de
            <strong>{{ $settlementInWords }}</strong> ({{ Money::format(-$finalAmount) }}), au titre des frais de remise en état ou autres motifs indiqués ci-dessous.
        @else
            Le présent bilan est arrêté à <strong>zéro dinar</strong> : le locataire est quitte de toute somme au titre de cette location.
        @endif
    </p>

    <h2>État des lieux de sortie</h2>
    <table class="checklist">
        <tr><td>Clés restituées (nombre)</td><td></td></tr>
        <tr><td>Index compteur électricité (STEG)</td><td></td></tr>
        <tr><td>Index compteur eau (SONEDE)</td><td></td></tr>
        <tr><td>Factures STEG / SONEDE soldées</td><td>☐ Oui &nbsp;&nbsp; ☐ Non</td></tr>
        <tr><td>État général du bien</td><td>☐ Bon &nbsp;&nbsp; ☐ Moyen &nbsp;&nbsp; ☐ Dégradations constatées</td></tr>
        <tr><td>Équipements / mobilier</td><td></td></tr>
        <tr><td style="height: 60px">Observations, dégradations, réserves</td><td></td></tr>
    </table>

    @if ($lease->notes)
        <p class="muted"><strong>Notes de la location :</strong> {{ $lease->notes }}</p>
    @endif

    <div class="signatures">
        <div>Le locataire — {{ $tenant->full_name }}<br>« Lu et approuvé »</div>
        <div>Le bailleur{{ $managerName ? ' — '.$managerName : '' }}<br>(signature et cachet)</div>
    </div>

    <footer>
        <span>Édité le {{ now()->format('d/m/Y à H:i') }} par {{ $printedBy }}</span>
        <span>Montants en dinars tunisiens (DT) · reçus annulés et factures annulées exclus</span>
    </footer>
</main>
</body>
</html>
