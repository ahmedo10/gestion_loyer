<?php

namespace App\Filament\Resources\Contracts\Pages;

use App\Filament\Actions\ContractActions;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Contract;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewContract extends ViewRecord
{
    protected static string $resource = ContractResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ContractActions::print(fn (Contract $record): Contract => $record),
            ContractActions::sign(),
            ContractActions::register(),
            ContractActions::applyRevision(),
            ContractActions::renew(),
            ActionGroup::make([
                EditAction::make(),
                ContractActions::terminate(),
                DeleteAction::make()->modalDescription('Le brouillon est supprimé ; la location n\'est pas modifiée.'),
            ]),
        ];
    }
}
