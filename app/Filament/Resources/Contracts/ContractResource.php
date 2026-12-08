<?php

namespace App\Filament\Resources\Contracts;

use App\Filament\Resources\Contracts\Pages\EditContract;
use App\Filament\Resources\Contracts\Pages\ListContracts;
use App\Filament\Resources\Contracts\Pages\ViewContract;
use App\Filament\Resources\Contracts\RelationManagers\AmendmentsRelationManager;
use App\Filament\Resources\Contracts\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Contracts\Schemas\ContractForm;
use App\Filament\Resources\Contracts\Schemas\ContractInfolist;
use App\Filament\Resources\Contracts\Tables\ContractsTable;
use App\Models\Contract;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Contrats de location : établis depuis une location, signés (texte figé), légalisés et enregistrés,
 * modifiés par avenant, renouvelés ou résiliés ; avec les pièces scannées du dossier.
 */
class ContractResource extends Resource
{
    protected static ?string $model = Contract::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Location';

    protected static ?int $navigationSort = 35;

    protected static ?string $modelLabel = 'contrat';

    protected static ?string $recordTitleAttribute = 'number';

    public static function getRecordTitle(?Model $record): string
    {
        return $record ? 'Contrat '.$record->number.' · '.$record->lease->tenant->full_name : 'Contrat';
    }

    public static function getNavigationBadge(): ?string
    {
        $expiring = Contract::query()->expiringWithin(30)->count();

        return $expiring > 0 ? (string) $expiring : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Contrats qui arrivent à échéance dans les 30 jours';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['lease.tenant', 'lease.property', 'amendments']);
    }

    public static function form(Schema $schema): Schema
    {
        return ContractForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ContractInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContractsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            AmendmentsRelationManager::class,
            DocumentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListContracts::route('/'),
            'view' => ViewContract::route('/{record}'),
            'edit' => EditContract::route('/{record}/edit'),
        ];
    }
}
