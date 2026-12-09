<?php

namespace App\Filament\Resources\Expenses;

use App\Enums\ExpenseStatus;
use App\Filament\Actions\ExpenseActions;
use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Models\Expense;
use App\Models\Property;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

/**
 * Dépenses : rattachées à un bien ou générales, saisies avec justificatif, puis validées ou refusées par le gérant.
 */
class ExpenseResource extends Resource
{
    protected static ?string $model = Expense::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'dépense';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category', 'property', 'creator', 'reviewer']);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::formComponents());
    }

    /**
     * Champs d'une dépense ; sans le choix du bien quand la dépense est saisie depuis la fiche d'un bien.
     *
     * @return array<int, Component>
     */
    public static function formComponents(bool $withProperty = true): array
    {
        return array_values(array_filter([
            Select::make('expense_category_id')
                ->label('Catégorie')
                ->relationship('category', 'name')
                ->searchable()
                ->preload()
                ->required(),
            $withProperty ? Select::make('property_id')
                ->label('Bien concerné')
                ->relationship('property', 'name')
                ->getOptionLabelFromRecordUsing(fn (Property $record): string => $record->displayName())
                ->searchable(['reference', 'name'])
                ->preload()
                ->placeholder('Dépense générale')
                ->helperText('Rattacher la dépense à un bien permet de suivre sa rentabilité.') : null,
            TextInput::make('amount')
                ->label('Montant')
                ->numeric()
                ->minValue(0.001)
                ->maxValue(Money::MAX_EXPENSE)
                ->suffix(Money::currency())
                ->required(),
            DatePicker::make('spent_on')
                ->label('Date')
                ->default(now())
                ->maxDate(now())
                ->required(),
            TextInput::make('supplier')
                ->label('Fournisseur')
                ->maxLength(150),
            Textarea::make('description')
                ->label('Description')
                ->rows(2)
                ->maxLength(255)
                ->columnSpanFull(),
            FileUpload::make('attachment_path')
                ->label('Justificatif')
                ->helperText('Facture ou ticket : PDF ou image, 5 Mo maximum.')
                ->disk('local')
                ->directory('expenses')
                ->visibility('private')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                ->maxSize(5120)
                ->openable()
                ->downloadable()
                ->columnSpanFull(),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('spent_on')->orderByDesc('id'))
            ->columns([
                TextColumn::make('spent_on')
                    ->label('Date')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('category.name')
                    ->label('Catégorie')
                    ->description(fn (Expense $record): ?string => $record->description)
                    ->searchable(),
                TextColumn::make('property.reference')
                    ->label('Bien')
                    ->placeholder('Général')
                    ->tooltip(fn (Expense $record): ?string => $record->property?->name)
                    ->sortable(),
                TextColumn::make('supplier')
                    ->label('Fournisseur')
                    ->placeholder('—')
                    ->searchable(),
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
                    ->description(fn (Expense $record): ?string => match ($record->status) {
                        ExpenseStatus::Rejected => $record->rejection_reason,
                        ExpenseStatus::Approved => $record->reviewer ? 'par '.$record->reviewer->name : null,
                        default => null,
                    }),
                TextColumn::make('creator.name')
                    ->label('Saisie par')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('expense_category_id')
                    ->label('Catégorie')
                    ->relationship('category', 'name')
                    ->preload(),
                SelectFilter::make('property_id')
                    ->label('Bien')
                    ->relationship('property', 'reference')
                    ->searchable()
                    ->preload(),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Du'),
                        DatePicker::make('until')->label('Au'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('spent_on', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('spent_on', '<=', $date))),
            ])
            ->recordActions(self::recordActions());
    }

    /**
     * Justificatif, validation, refus, modification et suppression d'une dépense.
     *
     * @return list<Action>
     */
    public static function recordActions(): array
    {
        return [
            Action::make('attachment')
                ->label('Justificatif')
                ->icon('heroicon-o-paper-clip')
                ->color('gray')
                ->visible(fn (Expense $record): bool => filled($record->attachment_path))
                ->url(fn (Expense $record): string => Storage::disk('local')->temporaryUrl($record->attachment_path, now()->addMinutes(10)), shouldOpenInNewTab: true),
            ExpenseActions::approve(),
            ExpenseActions::reject(),
            EditAction::make(),
            DeleteAction::make()
                ->after(function (Expense $record): void {
                    if ($record->attachment_path) {
                        Storage::disk('local')->delete($record->attachment_path);
                    }
                }),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageExpenses::route('/'),
        ];
    }
}
