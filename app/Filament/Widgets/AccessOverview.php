<?php

namespace App\Filament\Widgets;

use App\Actions\Access\ResolveAccessStatus;
use App\Enums\AccessDirection;
use App\Enums\AccessStatus;
use App\Enums\StayStatus;
use App\Filament\Pages\AccessAuthorizations;
use App\Filament\Resources\AccessDevices\AccessDeviceResource;
use App\Filament\Resources\AccessLogs\AccessLogResource;
use App\Models\AccessDevice;
use App\Models\AccessLog;
use App\Models\Student;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Builder;

/**
 * Contrôle d'accès du jour : passages, retours tardifs, pointeuses et résidents bloqués.
 */
class AccessOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 5;

    protected ?string $heading = 'Contrôle d\'accès';

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', AccessLog::class) && AccessDevice::query()->exists();
    }

    protected function getStats(): array
    {
        $today = AccessLog::query()->whereDate('occurred_at', today())->toBase()
            ->selectRaw('SUM(direction = ?) AS entries, SUM(direction = ?) AS exits', [AccessDirection::In->value, AccessDirection::Out->value])
            ->first();
        $lateReturns = AccessLog::query()->afterCurfew()->where('occurred_at', '>=', now()->subDay()->setTime(12, 0))->count();

        $devices = AccessDevice::query()->where('is_active', true)->get();
        $offline = $devices->reject->isOnline()->count();

        $blocked = $this->blockedCount();

        return [
            Stat::make('Passages aujourd\'hui', (int) $today->entries + (int) $today->exits)
                ->description(((int) $today->entries).' entrées · '.((int) $today->exits).' sorties')
                ->icon('heroicon-o-arrows-right-left')
                ->url(AccessLogResource::getUrl()),
            Stat::make('Retours après le couvre-feu', $lateReturns)
                ->description('Depuis hier midi')
                ->icon('heroicon-o-moon')
                ->color($lateReturns > 0 ? 'warning' : 'gray')
                ->url(AccessLogResource::getUrl(parameters: ['activeTab' => 'curfew'])),
            Stat::make('Pointeuses', ($devices->count() - $offline).' / '.$devices->count().' en ligne')
                ->description($offline > 0 ? "{$offline} hors ligne" : 'Toutes connectées')
                ->icon('heroicon-o-finger-print')
                ->color($offline > 0 ? 'danger' : 'success')
                ->url(AccessDeviceResource::getUrl()),
            Stat::make('Résidents bloqués', $blocked)
                ->description('Impayé ou suspension')
                ->icon('heroicon-o-no-symbol')
                ->color($blocked > 0 ? 'danger' : 'gray')
                ->url(AccessAuthorizations::getUrl(parameters: ['tableFilters' => ['access' => ['value' => AccessStatus::Unpaid->value]]])),
        ];
    }

    private function blockedCount(): int
    {
        return Student::query()
            ->whereHas('stays', fn (Builder $q) => $q->where('status', StayStatus::Active))
            ->has('accessIdentity')
            ->with('accessIdentity')
            ->withAccessFacts()
            ->get()
            ->filter(fn (Student $student): bool => in_array(app(ResolveAccessStatus::class)->handle($student), [AccessStatus::Unpaid, AccessStatus::Suspended], true))
            ->count();
    }
}
