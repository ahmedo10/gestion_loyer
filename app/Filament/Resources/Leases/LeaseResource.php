<?php

namespace App\Filament\Resources\Leases;

use App\Enums\LeaseStatus;
use App\Filament\Resources\Leases\Pages\EditLease;
use App\Filament\Resources\Leases\Pages\ListLeases;
use App\Filament\Resources\Leases\Pages\ViewLease;
use App\Filament\Resources\Leases\RelationManagers\ChargesRelationManager;
use App\Filament\Resources\Leases\RelationManagers\InvoicesRelationManager;
use App\Filament\Resources\Leases\Schemas\LeaseForm;
use App\Filament\Resources\Leases\Schemas\LeaseInfolist;
use App\Filament\Resources\Leases\Tables\LeasesTable;
use App\Models\Lease;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Locations : les créations et transitions passent par les actions métier (Nouvelle location, Remettre les clés,
 * Retour du bien, Annuler) ; la modification se limite aux conditions (dates, tarif, caution, remarques).
 */
class LeaseResource extends Resource
{
    protected static ?string $model = Lease::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Location';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'location';

    public static function getRecordTitle(?Model $record): string
    {
        return $record ? $record->reference.' · '.$record->tenant->full_name : 'Location';
    }

    public static function getNavigationBadge(): ?string
    {
        $arrivals = Lease::query()->reserved()->where('start_date', '<=', today())->count();

        return $arrivals > 0 ? (string) $arrivals : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Réservations qui doivent commencer (clés à remettre)';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['tenant', 'property', 'latestContract']);
    }

    public static function form(Schema $schema): Schema
    {
        return LeaseForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return LeaseInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return LeasesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            InvoicesRelationManager::class,
            ChargesRelationManager::class,
        ];
    }

    public static function canEdit(Model $record): bool
    {
        return in_array($record->status, LeaseStatus::occupying(), true) && parent::canEdit($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListLeases::route('/'),
            'view' => ViewLease::route('/{record}'),
            'edit' => EditLease::route('/{record}/edit'),
        ];
    }
}
