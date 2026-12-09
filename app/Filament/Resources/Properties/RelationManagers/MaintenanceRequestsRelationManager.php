<?php

namespace App\Filament\Resources\Properties\RelationManagers;

use App\Actions\Maintenance\ReportIssue;
use App\Enums\ExpenseStatus;
use App\Enums\MaintenanceStatus;
use App\Filament\Actions\MaintenanceActions;
use App\Filament\Resources\MaintenanceRequests\MaintenanceRequestResource;
use App\Models\MaintenanceRequest;
use App\Models\Tenant;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Interventions de maintenance du bien, avec leur coût (dépenses non refusées qu'elles ont occasionnées).
 * Réservé au gérant et à l'accueil, comme la page Maintenance.
 */
class MaintenanceRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'maintenanceRequests';

    protected static ?string $title = 'Maintenance';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->can('viewAny', MaintenanceRequest::class);
    }

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $unresolved = $ownerRecord->maintenanceRequests()->unresolved()->count();

        return $unresolved > 0 ? (string) $unresolved : null;
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'warning';
    }

    public static function getBadgeTooltip(Model $ownerRecord, string $pageClass): string
    {
        return 'Demandes en attente ou en cours';
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(MaintenanceRequestResource::formComponents(withProperty: false));
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['tenant', 'handler'])
                ->withSum(['expenses as cost' => fn (Builder $expenses) => $expenses->where('status', '!=', ExpenseStatus::Rejected)], 'amount'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('created_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('created_at')->label('Signalée le')->date('d/m/Y')->sortable(),
                TextColumn::make('title')
                    ->label('Intervention')
                    ->weight('bold')
                    ->description(fn (MaintenanceRequest $record): ?string => $record->resolution_note ?? $record->description)
                    ->wrap(),
                TextColumn::make('category')->label('Catégorie')->badge()->color('gray'),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->description(fn (MaintenanceRequest $record): ?string => match (true) {
                        $record->resolved_at !== null => $record->resolved_at->format('d/m/Y').($record->handler ? ' · '.$record->handler->name : ''),
                        $record->handler !== null => 'par '.$record->handler->name,
                        default => null,
                    }),
                TextColumn::make('cost')
                    ->label('Coût')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->placeholder('—')
                    ->alignEnd()
                    ->weight('bold')
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn ($state): string => Money::format($state ?? 0))),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(MaintenanceStatus::class),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Signaler un problème')
                    ->modalHeading('Nouvelle intervention sur ce bien')
                    ->using(fn (array $data): MaintenanceRequest => app(ReportIssue::class)->handle(
                        $data,
                        property: $this->getOwnerRecord(),
                        tenant: filled($data['tenant_id'] ?? null) ? Tenant::findOrFail($data['tenant_id']) : null,
                    )),
            ])
            ->recordActions([
                MaintenanceActions::start(),
                MaintenanceActions::resolve(),
                MaintenanceActions::addCost(),
                MaintenanceActions::reject(),
                EditAction::make(),
            ]);
    }
}
