<?php

namespace App\Filament\Resources\Stays\Pages;

use App\Enums\StayStatus;
use App\Filament\Actions\HousingActions;
use App\Filament\Resources\Stays\StayResource;
use App\Models\Stay;
use App\Models\Student;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewStay extends ViewRecord
{
    protected static string $resource = StayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            HousingActions::checkIn('approve', fn (Stay $record): Student => $record->student, fn (): null => null)
                ->label('Attribuer un lit')
                ->visible(fn (Stay $record): bool => $record->status === StayStatus::Pending),
            HousingActions::cancelRequest(),
            HousingActions::checkOut(fn (Stay $record): Stay => $record),
            HousingActions::transfer(fn (Stay $record): Stay => $record),
            Action::make('contract')
                ->label('Contrat')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->visible(fn (Stay $record): bool => $record->bed_id !== null)
                ->url(fn (Stay $record): string => route('contracts.show', $record), shouldOpenInNewTab: true),
            EditAction::make(),
        ];
    }
}
