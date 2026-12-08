@php
    use App\Support\Money;

    /** @var array<string, mixed> $report */
    $session = $report['session'];
    $isSession = $session !== null;
    $title = $isSession ? 'Arrêté de caisse' : 'Journal de caisse';
    $discrepancy = $isSession && $session->discrepancy !== null ? (float) $session->discrepancy : null;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ $businessName }}</title>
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
        .meta { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; margin: 14px 0; padding: 10px 12px; background: var(--soft); border-radius: 6px; }
        .meta dt { font-size: 10px; text-transform: uppercase; letter-spacing: .05em; color: var(--muted); }
        .meta dd { margin: 0; font-weight: 600; }
        h2 { font-size: 12px; text-transform: uppercase; letter-spacing: .06em; color: var(--accent); margin: 18px 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 4px 6px; border: 1px solid var(--line); vertical-align: top; }
        thead th { background: var(--soft); font-size: 10px; text-transform: uppercase; letter-spacing: .04em; text-align: left; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .mono { font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 10.5px; white-space: nowrap; }
        .in { color: var(--good); }
        .out { color: var(--bad); }
        tr.carry td, tfoot td { background: var(--soft); font-weight: 700; }
        .grid { display: grid; grid-template-columns: 1.2fr 1fr; gap: 18px; }
        .summary td:first-child { width: 62%; }
        .summary tr.total td { font-weight: 800; font-size: 12.5px; border-top: 2px solid var(--ink); }
        .gap-good { color: var(--good); } .gap-bad { color: var(--bad); } .gap-warn { color: var(--warn); }
        .stop { margin: 16px 0 0; padding: 10px 12px; border: 1px solid var(--ink); }
        .signatures { display: grid; grid-template-columns: repeat(3, 1fr); gap: 18px; margin-top: 26px; page-break-inside: avoid; }
        .signatures div { border-top: 1px dashed var(--muted); padding-top: 6px; min-height: 70px; text-align: center; color: var(--muted); }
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
                    @if ($taxId && $tradeRegister) · @endif
                    @if ($tradeRegister)RC : {{ $tradeRegister }}@endif
                    @if ($phone) · Tél. {{ $phone }}@endif
                </div>
            </div>
        </div>
        <div class="title">
            <h1>{{ $title }}</h1>
            @if ($isSession)
                <div><strong>Session n° {{ $session->id }}</strong> · {{ $session->isOpen() ? 'en cours' : 'clôturée' }}</div>
            @endif
            <div class="muted">Montants en dinars tunisiens (DT)</div>
        </div>
    </header>

    <dl class="meta">
        <div><dt>Du</dt><dd>{{ $report['from']->format('d/m/Y H:i') }}</dd></div>
        <div><dt>Au</dt><dd>{{ $report['until']->format('d/m/Y H:i') }}</dd></div>
        @if ($isSession)
            <div><dt>Ouverte par</dt><dd>{{ $session->openedByUser?->name ?? '—' }}</dd></div>
            <div><dt>Clôturée par</dt><dd>{{ $session->closedByUser?->name ?? 'Non clôturée' }}</dd></div>
        @else
            <div><dt>Reçus encaissés</dt><dd>{{ $report['receipts_count'] }}</dd></div>
            <div><dt>Sessions de caisse</dt><dd>{{ $report['sessions']->count() }}</dd></div>
        @endif
    </dl>

    <h2>Mouvements de caisse (espèces)</h2>
    <table>
        <thead>
        <tr>
            <th style="width: 13%">Date</th>
            <th style="width: 12%">N° pièce</th>
            <th>Libellé</th>
            <th style="width: 20%">Tiers</th>
            <th class="num" style="width: 11%">Recettes</th>
            <th class="num" style="width: 11%">Dépenses</th>
            @if ($isSession)<th class="num" style="width: 11%">Solde</th>@endif
        </tr>
        </thead>
        <tbody>
        @if ($isSession)
            <tr class="carry">
                <td>{{ $report['from']->format('d/m/Y H:i') }}</td>
                <td></td>
                <td colspan="2">Fond de caisse à l'ouverture</td>
                <td class="num"></td>
                <td class="num"></td>
                <td class="num">{{ Money::number($report['opening']) }}</td>
            </tr>
        @endif
        @forelse ($report['movements'] as $movement)
            <tr>
                <td class="mono">{{ $movement['date']->format($movement['with_time'] ? 'd/m/Y H:i' : 'd/m/Y') }}</td>
                <td class="mono">{{ $movement['reference'] }}</td>
                <td>{{ $movement['label'] }}</td>
                <td>{{ $movement['party'] }}</td>
                <td class="num in">{{ $movement['in'] !== null ? Money::number($movement['in']) : '' }}</td>
                <td class="num out">{{ $movement['out'] !== null ? Money::number($movement['out']) : '' }}</td>
                @if ($isSession)<td class="num">{{ Money::number($movement['balance']) }}</td>@endif
            </tr>
        @empty
            <tr><td colspan="{{ $isSession ? 7 : 6 }}" class="empty">Aucun mouvement d'espèces sur la période.</td></tr>
        @endforelse
        </tbody>
        <tfoot>
        <tr>
            <td colspan="4">Totaux de la période</td>
            <td class="num in">{{ Money::number($report['cash_in']) }}</td>
            <td class="num out">{{ Money::number($report['cash_out']) }}</td>
            @if ($isSession)<td class="num">{{ Money::number($report['expected']) }}</td>@endif
        </tr>
        </tfoot>
    </table>

    <div class="grid">
        <div>
            <h2>{{ $isSession ? 'Arrêté' : 'Récapitulatif' }}</h2>
            <table class="summary">
                @if ($isSession)
                    <tr><td>Fond de caisse à l'ouverture</td><td class="num">{{ Money::format($report['opening']) }}</td></tr>
                @endif
                <tr><td>Total des recettes en espèces ({{ $report['receipts_count'] }} reçu{{ $report['receipts_count'] > 1 ? 's' : '' }})</td><td class="num in">+ {{ Money::format($report['cash_in']) }}</td></tr>
                <tr><td>Total des dépenses validées</td><td class="num out">− {{ Money::format($report['cash_out']) }}</td></tr>
                @if ($isSession)
                    <tr class="total"><td>Solde théorique de caisse</td><td class="num">{{ Money::format($report['expected']) }}</td></tr>
                    @if ($session->closing_amount !== null)
                        <tr><td>Montant réel compté à la clôture</td><td class="num">{{ Money::format($session->closing_amount) }}</td></tr>
                        <tr>
                            <td>Écart de caisse {{ $discrepancy > 0 ? '(excédent)' : ($discrepancy < 0 ? '(manquant)' : '') }}</td>
                            <td class="num {{ $discrepancy == 0 ? 'gap-good' : ($discrepancy < 0 ? 'gap-bad' : 'gap-warn') }}">{{ $discrepancy > 0 ? '+ ' : '' }}{{ Money::format($session->discrepancy) }}</td>
                        </tr>
                    @else
                        <tr><td colspan="2" class="muted">Session non clôturée : montant compté et écart non encore établis.</td></tr>
                    @endif
                @else
                    <tr class="total"><td>Solde net de la période (recettes − dépenses)</td><td class="num">{{ Money::format($report['net']) }}</td></tr>
                @endif
            </table>
        </div>
        <div>
            <h2>Dépenses par catégorie</h2>
            <table>
                @forelse ($report['expenses_by_category'] as $category => $amount)
                    <tr><td>{{ $category }}</td><td class="num">{{ Money::format($amount) }}</td></tr>
                @empty
                    <tr><td class="empty">Aucune dépense validée.</td></tr>
                @endforelse
            </table>
        </div>
    </div>

    @if (! $isSession && $report['sessions']->isNotEmpty())
        <h2>Sessions de caisse de la période</h2>
        <table>
            <thead><tr><th>N°</th><th>Ouverture</th><th>Clôture</th><th class="num">Fond</th><th class="num">Théorique</th><th class="num">Compté</th><th class="num">Écart</th></tr></thead>
            <tbody>
            @foreach ($report['sessions'] as $row)
                <tr>
                    <td class="mono">{{ $row->id }}</td>
                    <td>{{ $row->opened_at->format('d/m/Y H:i') }} · {{ $row->openedByUser?->name }}</td>
                    <td>{{ $row->closed_at ? $row->closed_at->format('d/m/Y H:i').' · '.$row->closedByUser?->name : 'En cours' }}</td>
                    <td class="num">{{ Money::number($row->opening_amount) }}</td>
                    <td class="num">{{ $row->closed_at ? Money::number($row->expected_amount) : '—' }}</td>
                    <td class="num">{{ $row->closing_amount !== null ? Money::number($row->closing_amount) : '—' }}</td>
                    <td class="num {{ (float) $row->discrepancy < 0 ? 'gap-bad' : '' }}">{{ $row->discrepancy !== null ? Money::number($row->discrepancy) : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($report['cancelled']->isNotEmpty())
        <h2>Reçus en espèces annulés (pour contrôle, non comptés)</h2>
        <table>
            <thead><tr><th>N° reçu</th><th>Date</th><th>Locataire</th><th>Motif d'annulation</th><th class="num">Montant</th></tr></thead>
            <tbody>
            @foreach ($report['cancelled'] as $payment)
                <tr>
                    <td class="mono">{{ $payment->receipt_number }}</td>
                    <td class="mono">{{ $payment->paid_at->format('d/m/Y H:i') }}</td>
                    <td>{{ $payment->student?->full_name }}</td>
                    <td>{{ $payment->cancel_reason }}</td>
                    <td class="num">{{ Money::number($payment->amount) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($isSession && $session->notes)
        <p class="muted"><strong>Observations :</strong> {{ $session->notes }}</p>
    @endif

    <p class="stop">
        Arrêté le présent {{ $isSession ? 'état de caisse' : 'journal de caisse' }} à la somme de
        <strong>{{ $finalAmountInWords }}</strong>
        ({{ Money::format($isSession ? ($session->closing_amount ?? $report['expected']) : $report['net']) }}){{ $isSession && $session->closing_amount !== null ? ', montant réellement compté' : ($isSession ? ', solde théorique' : ', solde net de la période') }}.
    </p>

    <div class="signatures">
        <div>Le caissier{{ $isSession && $session->openedByUser ? ' — '.$session->openedByUser->name : '' }}</div>
        <div>Le contrôleur / comptable</div>
        <div>Le gérant (visa et cachet)</div>
    </div>

    <footer>
        <span>Édité le {{ now()->format('d/m/Y à H:i') }} par {{ $printedBy }}</span>
        <span>Recettes : reçus en espèces non annulés · Dépenses : dépenses validées</span>
    </footer>
</main>
</body>
</html>
