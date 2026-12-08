<?php

namespace App\Filament\Resources\Stays;

use App\Enums\StayStatus;
use App\Filament\Resources\Stays\Pages\EditStay;
use App\Filament\Resources\Stays\Pages\ListStays;
use App\Filament\Resources\Stays\Pages\ViewStay;
use App\Filament\Resources\Stays\Schemas\StayForm;
use App\Filament\Resources\Stays\Schemas\StayInfolist;
use App\Filament\Resources\Stays\Tables\StaysTable;
use App\Models\Stay;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Séjours : les créations et transitions passent par les actions métier (Installer, Départ...),
 * la modification se limite aux conditions (dates prévues, loyer, caution, remarques).
 */
class StayResource extends Resource
{
    protected static ?string $model = Stay::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Hébergement';

    protected static ?int $navigationSort = 30;

    protected static ?string $modelLabel = 'séjour';

    public static function getRecordTitle(?Model $record): string
    {
        return $record ? 'Séjour de '.$record->student->full_name : 'Séjour';
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = Stay::query()->pending()->count();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Demandes en attente';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['student', 'bed.room.building']);
    }

    public static function form(Schema $schema): Schema
    {
        return StayForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return StayInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return StaysTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            \App\Filament\Resources\Stays\RelationManagers\SubscriptionsRelationManager::class,
        ];
    }

    public static function canEdit(Model $record): bool
    {
        return in_array($record->status, [StayStatus::Pending, StayStatus::Active], true) && parent::canEdit($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStays::route('/'),
            'view' => ViewStay::route('/{record}'),
            'edit' => EditStay::route('/{record}/edit'),
        ];
    }
}
