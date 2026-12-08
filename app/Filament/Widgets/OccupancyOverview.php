<?php

namespace App\Filament\Widgets;

use App\Enums\LeaseStatus;
use App\Enums\MaintenancePriority;
use App\Filament\Resources\Leases\LeaseResource;
use App\Filament\Resources\MaintenanceRequests\MaintenanceRequestResource;
use App\Filament\Resources\Properties\PropertyResource;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\Tenant;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Chiffres clés du parc loué.
 */
class OccupancyOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Lease::class);
    }

    protected function getStats(): array
    {
        $available = Property::query()->available()->count();
        $occupied = Property::query()->available()->whereHas('activeLease')->count();
        $rate = $available > 0 ? (int) round($occupied * 100 / $available) : 0;

        $leases = Lease::query()->toBase()
            ->selectRaw('SUM(status = ? AND start_date <= CURDATE() + INTERVAL 7 DAY) AS arriving', [LeaseStatus::Reserved->value])
            ->selectRaw('SUM(status = ? AND planned_end_date <= CURDATE() + INTERVAL 30 DAY) AS ending_soon', [LeaseStatus::Active->value])
            ->first();

        return [
            Stat::make('Taux d\'occupation', $rate.' %')
                ->extraAttributes(['class' => 'lc-stat lc-stat-blue'])
                ->description("{$occupied} bien(s) loué(s) sur {$available}")
                ->icon('heroicon-o-chart-pie')
                ->color($rate >= 90 ? 'success' : ($rate >= 60 ? 'warning' : 'danger'))
                ->url(PropertyResource::getUrl()),
            Stat::make('Biens libres aujourd\'hui', Property::query()->available()->freeBetween(today(), today()->addDay())->count())
                ->extraAttributes(['class' => 'lc-stat lc-stat-teal'])
                ->description('Prêts à être loués')
                ->icon('heroicon-o-check-circle')
                ->color('success')
                ->url(PropertyResource::getUrl(parameters: ['tableFilters' => ['free_today' => ['isActive' => true]]])),
            Stat::make('Arrivées sous 7 jours', (int) $leases->arriving)
                ->extraAttributes(['class' => 'lc-stat lc-stat-violet'])
                ->description('Réservations à remettre')
                ->icon('heroicon-o-key')
                ->color((int) $leases->arriving > 0 ? 'warning' : 'gray')
                ->url(LeaseResource::getUrl(parameters: ['activeTab' => 'reserved'])),
            Stat::make('Fins sous 30 jours', (int) $leases->ending_soon)
                ->extraAttributes(['class' => 'lc-stat lc-stat-sky'])
                ->description(Tenant::query()->active()->count().' locataire(s) actif(s)')
                ->icon('heroicon-o-calendar')
                ->color('info')
                ->url(LeaseResource::getUrl(parameters: ['activeTab' => 'active'])),
            ...$this->maintenanceStats(),
        ];
    }

    /**
     * Demandes de maintenance non clôturées.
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
                ->extraAttributes(['class' => 'lc-stat lc-stat-orange'])
                ->description($urgent > 0 ? "{$urgent} urgente(s)" : 'Demandes à traiter')
                ->icon('heroicon-o-wrench-screwdriver')
                ->color($urgent > 0 ? 'danger' : ($unresolved > 0 ? 'warning' : 'gray'))
                ->url(MaintenanceRequestResource::getUrl()),
        ];
    }
}
