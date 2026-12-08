<?php

namespace App\Filament\Resources\ExpenseCategories;

use App\Filament\Resources\ExpenseCategories\Pages\ManageExpenseCategories;
use App\Models\ExpenseCategory;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Catégories de dépenses et suivi du budget mensuel (dépenses validées du mois en cours).
 */
class ExpenseCategoryResource extends Resource
{
    protected static ?string $model = ExpenseCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 40;

    protected static ?string $modelLabel = 'catégorie de dépenses';

    protected static ?string $pluralModelLabel = 'catégories de dépenses';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nom')
                    ->required()
                    ->maxLength(100)
                    ->unique(ignoreRecord: true),
                TextInput::make('monthly_budget')
                    ->label('Budget mensuel')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(Money::MAX_MONTHLY_BUDGET)
                    ->suffix(Money::currency())
                    ->helperText('Facultatif : signale les dépassements.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount('expenses')
                ->withSum(['expenses as spent_this_month' => fn (Builder $q) => $q->approved()->spentThisMonth()], 'amount'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('monthly_budget')
                    ->label('Budget mensuel')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('spent_this_month')
                    ->label('Dépensé ce mois')
                    ->formatStateUsing(fn ($state): string => Money::format($state ?? 0))
                    ->default(0)
                    ->alignEnd()
                    ->weight('bold')
                    ->color(fn (ExpenseCategory $record): ?string => $record->isOverBudget() ? 'danger' : null)
                    ->description(fn (ExpenseCategory $record): ?string => $record->isOverBudget() ? 'Budget dépassé' : null)
                    ->sortable(),
                TextColumn::make('expenses_count')
                    ->label('Dépenses')
                    ->numeric()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageExpenseCategories::route('/'),
        ];
    }
}
