<?php

namespace App\Filament\Resources\Contracts\Pages;

use App\Enums\ContractStatus;
use App\Filament\Actions\ContractActions;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Contract;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListContracts extends ListRecords
{
    protected static string $resource = ContractResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ContractActions::create('createContract', fn (): null => null)->label('Nouveau contrat'),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = Contract::query()->toBase()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $count = fn (ContractStatus ...$statuses): int => collect($statuses)->sum(fn (ContractStatus $status): int => (int) ($counts[$status->value] ?? 0));

        return [
            'in_force' => Tab::make('En vigueur')
                ->badge($count(...ContractStatus::inForce()))
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query) => $query->inForce()),
            'draft' => Tab::make('À signer')
                ->badge($count(ContractStatus::Draft))
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ContractStatus::Draft)),
            'to_register' => Tab::make('À enregistrer')
                ->badge($count(ContractStatus::Signed))
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ContractStatus::Signed)),
            'expiring' => Tab::make('Échéance proche')
                ->badge(Contract::query()->expiringWithin(30)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->expiringWithin(30)),
            'closed' => Tab::make('Clos')
                ->badge($count(ContractStatus::Renewed, ContractStatus::Terminated, ContractStatus::Expired))
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', [ContractStatus::Renewed, ContractStatus::Terminated, ContractStatus::Expired])),
            'all' => Tab::make('Tous'),
        ];
    }
}
