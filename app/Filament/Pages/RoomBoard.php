<?php

namespace App\Filament\Pages;

use App\Enums\BedStatus;
use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Enums\RoomStatus;
use App\Enums\StayStatus;
use App\Filament\Actions\BillingActions;
use App\Filament\Actions\HousingActions;
use App\Models\Bed;
use App\Models\Building;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\Stay;
use App\Models\Student;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection as SupportCollection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Plan des chambres : une carte par chambre (occupation, loyer, impayés du mois),
 * et le détail de la chambre choisie avec ses occupants et les opérations courantes.
 */
class RoomBoard extends Page
{
    protected string $view = 'filament.pages.room-board';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Hébergement';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Plan des chambres';

    protected static ?string $title = 'Plan des chambres';

    protected static ?string $slug = 'plan-des-chambres';

    /**
     * Mois des factures affichées, au format AAAA-MM.
     */
    #[Url(as: 'mois')]
    public string $month = '';

    #[Url(as: 'batiment')]
    public string $buildingId = '';

    /**
     * Filtre des cartes : '' (toutes), free (lit libre), full (pleine), outstanding (impayé du mois).
     */
    #[Url(as: 'filtre')]
    public string $filter = '';

    #[Url(as: 'recherche')]
    public string $search = '';

    #[Url(as: 'chambre')]
    public ?int $selectedRoomId = null;

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', Room::class);
    }

    public function mount(): void
    {
        $this->normalizeMonth();
    }

    public function updatedMonth(): void
    {
        $this->normalizeMonth();
    }

    public function selectRoom(int $roomId): void
    {
        $this->selectedRoomId = $this->selectedRoomId === $roomId ? null : $roomId;
    }

    public function closeRoom(): void
    {
        $this->selectedRoomId = null;
    }

    public function checkInAction(): Action
    {
        return HousingActions::checkIn('checkIn', fn (): null => null, fn (?Model $record): ?Bed => $record instanceof Bed ? $record : null)
            ->record(fn (array $arguments): ?Bed => Bed::find($arguments['bed'] ?? null))
            ->size(Size::Small);
    }

    public function checkOutAction(): Action
    {
        return HousingActions::checkOut(fn (Model $record): Stay => $record)
            ->record(fn (array $arguments): ?Stay => Stay::find($arguments['stay'] ?? null))
            ->size(Size::Small);
    }

    public function transferAction(): Action
    {
        return HousingActions::transfer(fn (Model $record): Stay => $record)
            ->record(fn (array $arguments): ?Stay => Stay::find($arguments['stay'] ?? null))
            ->size(Size::Small);
    }

    public function recordPaymentAction(): Action
    {
        return BillingActions::recordPayment(fn (?Model $record): ?Student => $record instanceof Student ? $record : null)
            ->record(fn (array $arguments): ?Student => Student::find($arguments['student'] ?? null))
            ->size(Size::Small);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $outstandingByRoom = $this->outstandingCountByRoom();
        $rooms = $this->rooms()
            ->each(function (Room $room) use ($outstandingByRoom): void {
                $room->setAttribute('board_state', $this->stateOf($room));
                $room->setAttribute('outstanding_count', $outstandingByRoom[$room->id] ?? 0);
            })
            ->filter(fn (Room $room): bool => match ($this->filter) {
                'free' => $room->board_state === 'partial' || $room->board_state === 'free',
                'full' => $room->board_state === 'full',
                'outstanding' => $room->outstanding_count > 0,
                default => true,
            });

        $selectedRoom = $this->selectedRoom();

        return [
            'rooms' => $rooms,
            'buildings' => Building::query()->orderBy('name')->pluck('name', 'id'),
            'monthOptions' => MonthlyHousing::monthOptions(),
            'monthLabel' => ucfirst($this->monthStart()->locale('fr')->translatedFormat('F Y')),
            'totals' => $this->totals(),
            'selectedRoom' => $selectedRoom,
            'invoicesByStay' => $selectedRoom ? $this->invoicesOfMonth($selectedRoom) : collect(),
        ];
    }

    /**
     * Chambres filtrées par bâtiment et par numéro, avec leur occupation actuelle.
     *
     * @return Collection<int, Room>
     */
    private function rooms(): Collection
    {
        return Room::query()
            ->with('building')
            ->withOccupancy()
            ->when($this->buildingId !== '', fn (Builder $query) => $query->where('building_id', $this->buildingId))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where('number', 'like', '%'.trim($this->search).'%'))
            ->orderBy(Building::query()->select('name')->whereColumn('buildings.id', 'rooms.building_id'))
            ->orderBy('number')
            ->get();
    }

    /**
     * free : aucun occupant ; partial : au moins un lit libre ; full : complète ; off : chambre indisponible.
     */
    private function stateOf(Room $room): string
    {
        return match (true) {
            $room->status !== RoomStatus::Available => 'off',
            $room->beds_occupied === 0 => 'free',
            $room->beds_occupied < $room->beds_in_service => 'partial',
            default => 'full',
        };
    }

    /**
     * Nombre d'occupants actuels de chaque chambre dont la facture du mois n'est pas soldée.
     *
     * @return array<int, int>
     */
    private function outstandingCountByRoom(): array
    {
        return Stay::query()
            ->join('beds', 'beds.id', '=', 'stays.bed_id')
            ->where('stays.status', StayStatus::Active)
            ->whereExists(Invoice::query()
                ->whereColumn('invoices.stay_id', 'stays.id')
                ->where('invoices.period', $this->month)
                ->whereIn('invoices.status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial]))
            ->groupBy('beds.room_id')
            ->selectRaw('beds.room_id, COUNT(*) AS total')
            ->pluck('total', 'room_id')
            ->map(fn ($total): int => (int) $total)
            ->all();
    }

    /**
     * @return array{billed: string, paid: string, remaining: string, occupied: int, beds: int}
     */
    private function totals(): array
    {
        $invoices = Invoice::query()->toBase()
            ->where('period', $this->month)
            ->where('kind', InvoiceKind::Rent)
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->selectRaw('COALESCE(SUM(amount), 0) AS billed, COALESCE(SUM(paid_amount), 0) AS paid')
            ->first();

        return [
            'billed' => $invoices->billed,
            'paid' => $invoices->paid,
            'remaining' => Money::fromMillimes(Money::toMillimes($invoices->billed) - Money::toMillimes($invoices->paid)),
            'occupied' => Stay::query()->active()->count(),
            'beds' => Bed::query()
                ->where('status', BedStatus::Active)
                ->whereHas('room', fn (Builder $query) => $query->where('status', RoomStatus::Available))
                ->count(),
        ];
    }

    private function selectedRoom(): ?Room
    {
        if ($this->selectedRoomId === null) {
            return null;
        }

        return Room::query()
            ->with(['building', 'beds.activeStay.student'])
            ->withOccupancy()
            ->find($this->selectedRoomId);
    }

    /**
     * Facture non annulée du mois de chaque séjour en cours de la chambre.
     *
     * @return SupportCollection<int, Invoice>
     */
    private function invoicesOfMonth(Room $room): SupportCollection
    {
        $stayIds = $room->beds->pluck('activeStay.id')->filter();

        return Invoice::query()
            ->whereIn('stay_id', $stayIds)
            ->where('period', $this->month)
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->get()
            ->keyBy('stay_id');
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
