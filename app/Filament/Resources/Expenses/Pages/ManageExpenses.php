<?php

namespace App\Filament\Resources\Expenses\Pages;

use App\Enums\ExpenseStatus;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Models\Expense;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageExpenses extends ManageRecords
{
    protected static string $resource = ExpenseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->mutateDataUsing(fn (array $data): array => [...$data, 'created_by' => auth()->id(), 'status' => ExpenseStatus::Pending]),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'pending' => Tab::make('À valider')
                ->badge(Expense::query()->pending()->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->pending()),
            'approved' => Tab::make('Validées')
                ->modifyQueryUsing(fn (Builder $query) => $query->approved()),
            'rejected' => Tab::make('Refusées')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', ExpenseStatus::Rejected)),
            'all' => Tab::make('Toutes'),
        ];
    }
}
