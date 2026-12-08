<?php

namespace App\Filament\Widgets;

use App\Enums\BedStatus;
use App\Enums\RoomStatus;
use App\Enums\StayStatus;
use App\Models\Bed;
use App\Models\Stay;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Taux d'occupation au 15 de chaque mois, sur douze mois.
 */
class OccupancyHistoryChart extends ChartWidget
{
    protected static ?int $sort = 2;

    protected ?string $heading = 'Occupation sur 12 mois';

    protected ?string $pollingInterval = null;

    protected ?string $maxHeight = '280px';

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Stay::class);
    }

    public function getDescription(): ?string
    {
        return 'Lits occupés au 15 du mois, rapportés aux '.$this->capacity().' lits disponibles aujourd\'hui';
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $months = RevenueHistoryChart::lastTwelveMonths();
        $capacity = $this->capacity();

        $occupied = $months->map(function (string $month): int {
            $day = Carbon::createFromFormat('Y-m-d', $month.'-15')->toDateString();

            return Stay::query()
                ->whereIn('status', [StayStatus::Active, StayStatus::Ended])
                ->whereDate('start_date', '<=', $day)
                ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>', $day))
                ->count();
        });

        return [
            'datasets' => [
                [
                    'label' => 'Taux d\'occupation (%)',
                    'data' => $occupied->map(fn (int $count): int => $capacity > 0 ? min(100, (int) round($count * 100 / $capacity)) : 0)->all(),
                    'backgroundColor' => '#3b82f6',
                    'borderRadius' => 4,
                ],
                [
                    'label' => 'Résidents logés',
                    'data' => $occupied->all(),
                    'type' => 'line',
                    'yAxisID' => 'students',
                    'borderColor' => '#f59e0b',
                    'backgroundColor' => '#f59e0b',
                    'tension' => 0.3,
                ],
            ],
            'labels' => $months->map(fn (string $month): string => RevenueHistoryChart::shortLabel($month))->all(),
        ];
    }

    protected function getOptions(): RawJs
    {
        return RawJs::make(<<<'JS'
            {
                scales: {
                    y: { beginAtZero: true, max: 100, ticks: { callback: (value) => value + ' %' } },
                    students: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, ticks: { precision: 0 } },
                },
            }
        JS);
    }

    private function capacity(): int
    {
        return Bed::query()
            ->where('status', BedStatus::Active)
            ->whereHas('room', fn (Builder $q) => $q->where('status', RoomStatus::Available))
            ->count();
    }
}
