@php
    /** @var \App\Models\AccessDevice $device */
    /** @var array<string, mixed> $report */
    /** @var \Illuminate\Support\Collection<int, array{card_no: string, doors?: array<int, int>, pin?: ?string, resident: ?string}> $cards */
    $result = $report['result'] ?? null;
    [$resultLabel, $resultColor] = match ($result) {
        'ok' => ['OK', 'success'],
        'partial' => ['Partiel', 'warning'],
        'failed' => ['Échec', 'danger'],
        'simulation' => ['Simulation', 'info'],
        'probe' => ['Test du contrôleur', 'info'],
        default => ['Inconnu', 'gray'],
    };
    $foyerCards = $cards->whereNotNull('resident');
@endphp

<div class="space-y-6">
    <div class="grid grid-cols-2 gap-4 sm:grid-cols-4">
        <div>
            <div class="text-xs text-gray-500 dark:text-gray-400">Résultat</div>
            <x-filament::badge :color="$resultColor">{{ $resultLabel }}</x-filament::badge>
        </div>
        <div>
            <div class="text-xs text-gray-500 dark:text-gray-400">Reçu le</div>
            <div class="font-semibold">{{ $device->last_report_at->format('d/m/Y H:i') }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ $device->last_report_at->diffForHumans() }}</div>
        </div>
        <div>
            <div class="text-xs text-gray-500 dark:text-gray-400">Résidents à jour</div>
            <div class="font-semibold">
                @if (isset($report['processed']))
                    {{ $report['applied'] ?? 0 }} / {{ $report['processed'] }}
                @else
                    —
                @endif
            </div>
        </div>
        <div>
            <div class="text-xs text-gray-500 dark:text-gray-400">Badges sur le contrôleur</div>
            <div class="font-semibold">{{ $report['cards_total'] ?? $cards->count() }}</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">dont {{ $foyerCards->count() }} écrit(s) par Foyer</div>
        </div>
    </div>

    @if (! empty($report['message']))
        <div @class([
            'rounded-lg px-4 py-3 text-sm',
            'bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400' => $result === 'ok',
            'bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400' => $result === 'partial',
            'bg-danger-50 text-danger-700 dark:bg-danger-500/10 dark:text-danger-400' => $result === 'failed',
            'bg-gray-50 text-gray-700 dark:bg-white/5 dark:text-gray-300' => ! in_array($result, ['ok', 'partial', 'failed'], true),
        ])>
            {{ $report['message'] }}
        </div>
    @endif

    @if (! empty($report['failed']))
        <div class="text-sm">
            <span class="font-semibold text-danger-600 dark:text-danger-400">PIN en erreur :</span>
            {{ implode(', ', $report['failed']) }}
        </div>
    @endif

    <div>
        <div class="mb-2 text-sm font-semibold">Badges lus sur le contrôleur</div>
        @if ($cards->isEmpty())
            <p class="text-sm text-gray-500 dark:text-gray-400">
                Aucun badge transmis : le contrôleur ne permet pas de lister ses cartes, ou le passage a échoué avant la lecture.
            </p>
        @else
            <div class="max-h-96 overflow-y-auto rounded-lg border border-gray-200 dark:border-white/10">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 bg-gray-50 text-left text-xs uppercase text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                        <tr>
                            <th class="px-3 py-2">ID utilisateur</th>
                            <th class="px-3 py-2">N° de badge</th>
                            <th class="px-3 py-2">Portes</th>
                            <th class="px-3 py-2">Résident</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                        @foreach ($cards as $card)
                            <tr>
                                <td class="px-3 py-1.5 font-mono">{{ $card['user_id'] ?? '—' }}</td>
                                <td class="px-3 py-1.5 font-mono">{{ $card['card_no'] }}</td>
                                <td class="px-3 py-1.5">{{ empty($card['doors']) ? '—' : implode(', ', $card['doors']) }}</td>
                                <td class="px-3 py-1.5">
                                    @if ($card['resident'])
                                        {{ $card['resident'] }} <span class="text-gray-500 dark:text-gray-400">· PIN {{ $card['pin'] }}</span>
                                    @else
                                        <span class="text-gray-500 dark:text-gray-400">Carte saisie dans Smart PSS</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
