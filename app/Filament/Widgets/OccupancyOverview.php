<?php

namespace App\Filament\Widgets;

use App\Enums\BedStatus;
use App\Enums\MaintenancePriority;
use App\Enums\RoomStatus;
use App\Enums\StayStatus;
use App\Enums\StudentStatus;
use App\Filament\Resources\MaintenanceRequests\MaintenanceRequestResource;
use App\Filament\Resources\Rooms\RoomResource;
use App\Filament\Resources\Stays\StayResource;
use App\Models\Bed;
use App\Models\MaintenanceRequest;
use App\Models\Stay;
use App\Models\Student;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Chiffres clés de l'hébergement.
 */
class OccupancyOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Stay::class);
    }

    protected function getStats(): array
    {
        $bedsAvailable = Bed::query()
            ->where('status', BedStatus::Active)
            ->whereHas('room', fn (Builder $q) => $q->where('status', RoomStatus::Available))
            ->count();

        $stays = Stay::query()->toBase()
            ->selectRaw('SUM(status = ?) AS active, SUM(status = ?) AS pending', [StayStatus::Active->value, StayStatus::Pending->value])
            ->selectRaw('SUM(status = ? AND planned_end_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY) AS ending_soon', [StayStatus::Active->value])
            ->first();

        $occupied = (int) $stays->active;
        $rate = $bedsAvailable > 0 ? (int) round($occupied * 100 / $bedsAvailable) : 0;

        return [
            Stat::make('Taux d\'occupation', $rate.' %')
                ->description("{$occupied} lits occupés sur {$bedsAvailable}")
                ->icon('heroicon-o-chart-pie')
                ->color($rate >= 90 ? 'danger' : ($rate >= 70 ? 'warning' : 'success'))
                ->url(RoomResource::getUrl()),
            Stat::make('Lits libres', max(0, $bedsAvailable - $occupied))
                ->description('Prêts à accueillir un résident')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->url(RoomResource::getUrl(parameters: ['tableFilters' => ['has_free_bed' => ['isActive' => true]]])),
            Stat::make('Demandes en attente', (int) $stays->pending)
                ->description('À traiter')
                ->icon('heroicon-o-inbox')
                ->color((int) $stays->pending > 0 ? 'warning' : 'gray')
                ->url(StayResource::getUrl(parameters: ['activeTab' => 'pending'])),
            Stat::make('Départs sous 30 jours', (int) $stays->ending_soon)
                ->description(Student::query()->where('status', StudentStatus::Active)->count().' résidents actifs au total')
                ->icon('heroicon-o-calendar')
                ->color('info'),
            ...$this->maintenanceStats(),
        ];
    }

    /**
     * Demandes de maintenance non clôturées, visibles du gérant et de l'accueil.
     *
     * @return array<int, Stat>
     */
    private function maintenanceStats(): array
    {
        if (! auth()->user()->can('viewAny', MaintenanceRequest::class)) {
            return [];
        }

        $unresolved = MaintenanceRequest::query()->unresolved()->count();
        $urgent = MaintenanceRequest::query()->unresolved()->where('priority', MaintenancePriority::Urgent)->count();

        return [
            Stat::make('Maintenance', $unresolved)
                ->description($urgent > 0 ? "{$urgent} urgente(s)" : 'Demandes à traiter')
                ->icon('heroicon-o-wrench-screwdriver')
                ->color($urgent > 0 ? 'danger' : ($unresolved > 0 ? 'warning' : 'gray'))
                ->url(MaintenanceRequestResource::getUrl()),
        ];
    }
}
