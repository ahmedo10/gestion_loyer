<?php

namespace App\Filament\Resources\Students\Pages;

use App\Enums\StudentStatus;
use App\Filament\Actions\AccessActions;
use App\Filament\Actions\BillingActions;
use App\Filament\Actions\HousingActions;
use App\Filament\Resources\Students\StudentResource;
use App\Models\Student;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewStudent extends ViewRecord
{
    protected static string $resource = StudentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            HousingActions::checkIn('checkIn', fn (Student $record): Student => $record, fn (): null => null)
                ->visible(fn (Student $record): bool => $record->status === StudentStatus::Active && $record->activeStay === null),
            HousingActions::checkOut(fn (Student $record) => $record->activeStay),
            HousingActions::transfer(fn (Student $record) => $record->activeStay),
            BillingActions::recordPayment(fn (Student $record): Student => $record),
            BillingActions::setStandingDiscount(fn (Student $record): Student => $record),
            AccessActions::assignIdentity(fn (Student $record): Student => $record, 'accessIdentity'),
            EditAction::make(),
            HousingActions::restoreStudent(fn (Student $record): Student => $record),
            ActionGroup::make([
                HousingActions::archiveStudent(fn (Student $record): Student => $record)->label('Archiver le dossier'),
                DeleteAction::make(),
            ]),
        ];
    }
}
