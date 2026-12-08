<?php

namespace App\Filament\Resources\Rooms\Schemas;

use App\Models\Room;
use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RoomInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('building.name')
                            ->label('Bâtiment'),
                        TextEntry::make('floor')
                            ->label('Étage')
                            ->formatStateUsing(fn (Room $record): string => $record->floorLabel()),
                        TextEntry::make('beds_occupied')
                            ->label('Occupation')
                            ->formatStateUsing(fn (Room $record): string => "{$record->beds_occupied} lit(s) occupé(s) sur {$record->beds_in_service}"),
                        TextEntry::make('monthly_fee')
                            ->label('Loyer mensuel par lit')
                            ->formatStateUsing(fn ($state): ?string => Money::format($state)),
                        TextEntry::make('status')
                            ->label('Statut')
                            ->badge(),
                        TextEntry::make('notes')
                            ->label('Remarques')
                            ->placeholder('—')
                            ->columnSpan(3),
                    ]),
            ]);
    }
}
