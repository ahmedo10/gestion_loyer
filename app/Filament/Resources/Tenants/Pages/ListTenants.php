<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Filament\Resources\Tenants\TenantResource;
use App\Models\Tenant;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Liste des locataires : dossiers actifs par défaut, archives dans leur propre onglet.
 */
class ListTenants extends ListRecords
{
    protected static string $resource = TenantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'actifs' => Tab::make('Actifs')
                ->icon(Heroicon::OutlinedUserGroup)
                ->badge(fn (): int => Tenant::query()->active()->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->active()),
            'archives' => Tab::make('Archivés')
                ->icon(Heroicon::OutlinedArchiveBox)
                ->badge(fn (): int => Tenant::query()->archived()->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->archived()->with('archivedBy')),
            'tous' => Tab::make('Tous'),
        ];
    }

    public function getDefaultActiveTab(): string
    {
        return 'actifs';
    }
}
