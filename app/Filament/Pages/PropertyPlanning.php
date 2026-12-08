<?php

namespace App\Filament\Pages;

use App\Enums\LeaseStatus;
use App\Enums\PropertyType;
use App\Models\Building;
use App\Models\Lease;
use App\Models\Property;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Planning des biens : une ligne par bien, une colonne par jour du mois,
 * avec les locations en cours, les réservations et les locations terminées.
 */
class PropertyPlanning extends Page
{
    protected string $view = 'filament.pages.property-planning';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Location';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Planning';

    protected static ?string $title = 'Planning des biens';

    protected static ?string $slug = 'planning';

    /**
     * Mois affiché, au format AAAA-MM.
     */
    #[Url(as: 'mois')]
    public string $month = '';

    #[Url(as: 'type')]
    public string $type = '';

    #[Url(as: 'immeuble')]
    public string $buildingId = '';

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', Lease::class);
    }

    public function mount(): void
    {
        $this->normalizeMonth();
    }

    public function updatedMonth(): void
    {
        $this->normalizeMonth();
    }

    public function shiftMonth(int $offset): void
    {
        $this->month = $this->monthStart()->addMonths($offset)->format('Y-m');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $start = $this->monthStart();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $properties = $this->properties($start, $end);

        return [
            'days' => collect(range(0, $start->daysInMonth - 1))->map(fn (int $offset): Carbon => $start->copy()->addDays($offset)),
            'properties' => $properties,
            'bars' => $properties->mapWithKeys(fn (Property $property): array => [$property->id => $this->bars($property, $start, $end)]),
            'monthLabel' => ucfirst($start->locale('fr')->translatedFormat('F Y')),
            'types' => collect(PropertyType::cases())->mapWithKeys(fn (PropertyType $type): array => [$type->value => $type->getLabel()]),
            'buildings' => Building::query()->orderBy('name')->pluck('name', 'id'),
        ];
    }

    /**
     * Biens filtrés, avec les locations qui touchent le mois affiché.
     *
     * @return Collection<int, Property>
     */
    private function properties(Carbon $start, Carbon $end): Collection
    {
        return Property::query()
            ->when($this->type !== '', fn (Builder $query) => $query->where('type', $this->type))
            ->when($this->buildingId !== '', fn (Builder $query) => $query->where('building_id', $this->buildingId))
            ->with(['leases' => fn ($query) => $query
                ->with('tenant')
                ->whereIn('status', [LeaseStatus::Reserved, LeaseStatus::Active, LeaseStatus::Ended])
                ->where('start_date', '<=', $end->toDateString())
                ->where(fn (Builder $q) => $q
                    ->where(fn (Builder $ended) => $ended->whereNotNull('end_date')->where('end_date', '>=', $start->toDateString()))
                    ->orWhere(fn (Builder $open) => $open->whereNull('end_date')->where(fn (Builder $p) => $p
                        ->whereNull('planned_end_date')
                        ->orWhere('planned_end_date', '>=', $start->toDateString())
                        ->orWhere('status', LeaseStatus::Active))))
                ->orderBy('start_date')])
            ->orderBy('type')
            ->orderBy('reference')
            ->get();
    }

    /**
     * Barres d'occupation du bien, en colonnes de la grille (1 = premier jour du mois).
     *
     * @return list<array{lease: Lease, from: int, span: int, label: string, tooltip: string, status: string}>
     */
    private function bars(Property $property, Carbon $start, Carbon $end): array
    {
        return $property->leases
            ->map(function (Lease $lease) use ($start, $end): array {
                $until = $lease->end_date
                    ?? ($lease->status === LeaseStatus::Active ? ($lease->planned_end_date?->max(today()) ?? $end) : ($lease->planned_end_date ?? $end));
                $from = $lease->start_date->max($start);
                $to = $until->copy()->min($end);

                return [
                    'lease' => $lease,
                    'from' => (int) $start->diffInDays($from) + 1,
                    'span' => max(1, (int) $from->diffInDays($to) + 1),
                    'label' => $lease->tenant->full_name,
                    'tooltip' => $lease->reference.' · '.$lease->tenant->full_name.' · '.$lease->start_date->format('d/m/Y').' → '.(($lease->end_date ?? $lease->planned_end_date)?->format('d/m/Y') ?? 'sans fin').' · '.$lease->status->getLabel(),
                    'status' => $lease->status->value,
                ];
            })
            ->values()
            ->all();
    }

    private function monthStart(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->month.'-01')->startOfDay();
    }

    private function normalizeMonth(): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }
    }
}
