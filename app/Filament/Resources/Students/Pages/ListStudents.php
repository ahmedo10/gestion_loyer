<?php

namespace App\Filament\Resources\Students\Pages;

use App\Filament\Resources\Students\StudentResource;
use App\Models\Student;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Liste des résidents : dossiers actifs par défaut, archives dans leur propre onglet.
 */
class ListStudents extends ListRecords
{
    protected static string $resource = StudentResource::class;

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
                ->badge(fn (): int => Student::query()->active()->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->active()),
            'archives' => Tab::make('Archivés')
                ->icon(Heroicon::OutlinedArchiveBox)
                ->badge(fn (): int => Student::query()->archived()->count())
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->archived()->withBalance()->with('archivedBy')),
            'tous' => Tab::make('Tous'),
        ];
    }

    public function getDefaultActiveTab(): string
    {
        return 'actifs';
    }
}
