<?php

namespace App\Filament\Resources\Properties\RelationManagers;

use App\Enums\ExpenseStatus;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Models\Expense;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Dépenses rattachées au bien : saisie (à valider par le gérant), validation, justificatifs, total par année.
 * Réservé au gérant et au comptable, comme la page Dépenses.
 */
class ExpensesRelationManager extends RelationManager
{
    protected static string $relationship = 'expenses';

    protected static ?string $title = 'Dépenses';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('viewAny', Expense::class);
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $pending = $ownerRecord->expenses()->pending()->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'warning';
    }

    public static function getBadgeTooltip(Model $ownerRecord, string $pageClass): string
    {
        return 'Dépenses à valider';
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(ExpenseResource::formComponents(withProperty: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'reviewer']))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('spent_on')->orderByDesc('id'))
            ->columns([
                TextColumn::make('spent_on')->label('Date')->date('d/m/Y')->sortable(),
                TextColumn::make('category.name')
                    ->label('Catégorie')
                    ->description(fn (Expense $record): ?string => $record->description),
                TextColumn::make('supplier')->label('Fournisseur')->placeholder('—'),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->alignEnd()
                    ->weight('bold')
                    ->sortable()
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state): string => Money::format($state ?? 0))),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->description(fn (Expense $record): ?string => $record->status === ExpenseStatus::Rejected ? $record->rejection_reason : null),
            ])
            ->filters([
                SelectFilter::make('year')
                    ->label('Année')
                    ->options(fn (): array => $this->getOwnerRecord()->expenses()
                        ->selectRaw('YEAR(spent_on) AS year')
                        ->distinct()
                        ->orderByDesc('year')
                        ->pluck('year', 'year')
                        ->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when($data['value'] ?? null, fn (Builder $q, $year) => $q->whereYear('spent_on', $year))),
                SelectFilter::make('status')->label('Statut')->options(ExpenseStatus::class),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Ajouter une dépense')
                    ->modalHeading('Nouvelle dépense pour ce bien')
                    ->mutateDataUsing(fn (array $data): array => [...$data, 'created_by' => auth()->id(), 'status' => ExpenseStatus::Pending]),
            ])
            ->recordActions(ExpenseResource::recordActions());
    }
}
