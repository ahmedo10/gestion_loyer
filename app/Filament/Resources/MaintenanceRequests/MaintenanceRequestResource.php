<?php

namespace App\Filament\Resources\MaintenanceRequests;

use App\Enums\ExpenseStatus;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Filament\Actions\MaintenanceActions;
use App\Filament\Resources\MaintenanceRequests\Pages\ManageMaintenanceRequests;
use App\Filament\Resources\Tenants\TenantResource;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\Tenant;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Pannes, réparations et réclamations sur les biens, suivies jusqu'à leur résolution.
 */
class MaintenanceRequestResource extends Resource
{
    protected static ?string $model = MaintenanceRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|UnitEnum|null $navigationGroup = 'Location';

    protected static ?int $navigationSort = 50;

    protected static ?string $navigationLabel = 'Maintenance';

    protected static ?string $modelLabel = 'demande de maintenance';

    protected static ?string $pluralModelLabel = 'demandes de maintenance';

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationBadge(): ?string
    {
        $count = MaintenanceRequest::query()->unresolved()->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return MaintenanceRequest::query()->unresolved()->where('priority', MaintenancePriority::Urgent)->exists() ? 'danger' : 'warning';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['property', 'tenant', 'handler'])
            ->withSum(['expenses as cost' => fn (Builder $expenses) => $expenses->where('status', '!=', ExpenseStatus::Rejected)], 'amount');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components(self::formComponents());
    }

    /**
     * Champs d'une demande ; sans le bien depuis la fiche d'un bien, qui le fixe.
     *
     * @return array<int, Component>
     */
    public static function formComponents(bool $withProperty = true): array
    {
        return array_values(array_filter([
            TextInput::make('title')
                ->label('Problème')
                ->placeholder('Robinet qui fuit, prise hors service…')
                ->required()
                ->maxLength(150)
                ->columnSpanFull(),
            Select::make('category')
                ->label('Catégorie')
                ->options(MaintenanceCategory::class)
                ->default(MaintenanceCategory::Other)
                ->required(),
            Select::make('priority')
                ->label('Priorité')
                ->options(MaintenancePriority::class)
                ->default(MaintenancePriority::Normal)
                ->required(),
            $withProperty ? Select::make('property_id')
                ->label('Bien')
                ->placeholder('Général')
                ->options(fn (): array => Property::query()->orderBy('reference')->get()
                    ->mapWithKeys(fn (Property $property): array => [$property->id => $property->displayName()])
                    ->all())
                ->searchable() : null,
            Select::make('tenant_id')
                ->label('Signalée par')
                ->placeholder('Personnel')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => Tenant::query()->search($search)->limit(20)->get()
                    ->mapWithKeys(fn (Tenant $tenant): array => [$tenant->id => $tenant->optionLabel()])
                    ->all())
                ->getOptionLabelUsing(fn ($value): ?string => Tenant::find($value)?->optionLabel()),
            Textarea::make('description')
                ->label('Détails')
                ->rows(3)
                ->maxLength(1000)
                ->columnSpanFull(),
        ]));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query
                ->orderByRaw('CASE WHEN priority = ? THEN 0 ELSE 1 END', [MaintenancePriority::Urgent->value])
                ->orderByDesc('created_at'))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Signalée le')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (MaintenanceRequest $record): string => $record->created_at->diffForHumans())
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Problème')
                    ->weight('bold')
                    ->description(fn (MaintenanceRequest $record): ?string => $record->description)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('category')
                    ->label('Catégorie')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('priority')
                    ->label('Priorité')
                    ->badge(),
                TextColumn::make('property_id')
                    ->label('Bien')
                    ->state(fn (MaintenanceRequest $record): string => $record->locationLabel()),
                TextColumn::make('tenant.last_name')
                    ->label('Signalée par')
                    ->formatStateUsing(fn (MaintenanceRequest $record): string => $record->tenant->full_name)
                    ->description(fn (MaintenanceRequest $record): ?string => $record->tenant?->phone)
                    ->url(fn (MaintenanceRequest $record): ?string => $record->tenant_id ? TenantResource::getUrl('view', ['record' => $record->tenant_id]) : null)
                    ->placeholder('Personnel'),
                TextColumn::make('cost')
                    ->label('Coût')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->placeholder('—')
                    ->alignEnd()
                    ->weight('bold'),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->description(fn (MaintenanceRequest $record): ?string => match (true) {
                        $record->isClosed() => trim(($record->resolution_note ?? '').' · '.$record->resolved_at?->format('d/m/Y'), ' ·'),
                        $record->handler !== null => 'par '.$record->handler->name,
                        default => null,
                    }),
            ])
            ->filters([
                SelectFilter::make('category')
                    ->label('Catégorie')
                    ->options(MaintenanceCategory::class),
                SelectFilter::make('priority')
                    ->label('Priorité')
                    ->options(MaintenancePriority::class),
            ])
            ->recordActions([
                MaintenanceActions::start(),
                MaintenanceActions::resolve(),
                MaintenanceActions::addCost(),
                MaintenanceActions::reject(),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageMaintenanceRequests::route('/'),
        ];
    }
}
