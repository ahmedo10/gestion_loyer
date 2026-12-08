<?php

namespace App\Filament\Widgets;

use App\Enums\InvoiceStatus;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Loyers facturés, encaissements et dépenses validées des douze derniers mois.
 */
class RevenueHistoryChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Recettes sur 12 mois';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '280px';

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Invoice::class);
    }

    public function getDescription(): ?string
    {
        return 'Montants mensuels en '.Money::currency();
    }

    protected function getType(): string
    {
        return 'line';
    }

    protected function getData(): array
    {
        $months = self::lastTwelveMonths();
        $from = Carbon::createFromFormat('Y-m-d', $months->first().'-01')->startOfDay();

        $billed = Invoice::query()->toBase()
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->where('period', '>=', $months->first())
            ->selectRaw('period, SUM(amount) AS total')
            ->groupBy('period')
            ->pluck('total', 'period');

        $collected = Payment::query()->valid()->toBase()
            ->where('paid_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(paid_at, '%Y-%m') AS month, SUM(amount) AS total")
            ->groupBy('month')
            ->pluck('total', 'month');

        $datasets = [
            self::dataset('Facturé', $months, $billed, '#94a3b8', dashed: true),
            self::dataset('Encaissé', $months, $collected, '#16a34a'),
        ];

        if (auth()->user()->can('viewAny', Expense::class)) {
            $spent = Expense::query()->approved()->toBase()
                ->where('spent_on', '>=', $from->toDateString())
                ->selectRaw("DATE_FORMAT(spent_on, '%Y-%m') AS month, SUM(amount) AS total")
                ->groupBy('month')
                ->pluck('total', 'month');
            $datasets[] = self::dataset('Dépenses', $months, $spent, '#dc2626');
        }

        return [
            'datasets' => $datasets,
            'labels' => $months->map(fn (string $month): string => self::shortLabel($month))->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { callback: (value) => value.toLocaleString('fr-FR') },
                    },
                },
                plugins: {
                    tooltip: {
                        callbacks: {
                            label: (context) => context.dataset.label + ' : ' + context.parsed.y.toLocaleString('fr-FR', { minimumFractionDigits: 3, maximumFractionDigits: 3 }).replace(',', '.'),
                        },
                    },
                },
            }
        JS);
    }

    /**
     * Les onze mois précédents et le mois courant, au format AAAA-MM.
     *
     * @return Collection<int, string>
     */
    public static function lastTwelveMonths(): Collection
    {
        return collect(range(11, 0))->map(fn (int $ago): string => now()->startOfMonth()->subMonths($ago)->format('Y-m'));
    }

    public static function shortLabel(string $month): string
    {
        return ucfirst(Carbon::createFromFormat('Y-m-d', $month.'-01')->locale('fr')->translatedFormat('M Y'));
    }

    /**
     * @param  Collection<int, string>  $months
     * @param  Collection<string, mixed>  $totals
     * @return array<string, mixed>
     */
    private static function dataset(string $label, Collection $months, Collection $totals, string $color, bool $dashed = false): array
    {
        return [
            'label' => $label,
            'data' => $months->map(fn (string $month): float => round((float) ($totals[$month] ?? 0), 3))->all(),
            'borderColor' => $color,
            'backgroundColor' => $color,
            'borderDash' => $dashed ? [6, 4] : [],
            'tension' => 0.3,
            'pointRadius' => 3,
        ];
    }
}
