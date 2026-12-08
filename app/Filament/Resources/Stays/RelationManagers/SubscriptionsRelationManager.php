<?php

namespace App\Filament\Resources\Stays\RelationManagers;

use App\Models\StaySubscription;
use App\Models\SubscriptionService;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Options et services additionnels souscrits pour ce séjour (Bus, Frigo, TV...).
 */
class SubscriptionsRelationManager extends RelationManager
{
    protected static string $relationship = 'subscriptions';

    protected static ?string $title = 'Options & Abonnements';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('subscription_service_id')
                    ->label('Option / Service')
                    ->options(SubscriptionService::query()->where('is_active', true)->pluck('name', 'id'))
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, callable $set) {
                        if ($state) {
                            $service = SubscriptionService::find($state);
                            if ($service) {
                                $set('monthly_price', $service->default_monthly_price);
                            }
                        }
                    }),
                TextInput::make('monthly_price')
                    ->label('Tarif mensuel')
                    ->required()
                    ->numeric()
                    ->suffix(Money::currency()),
                DatePicker::make('start_date')
                    ->label('Date début')
                    ->required()
                    ->default(now()),
                DatePicker::make('planned_end_date')
                    ->label('Date fin prévue'),
                Select::make('status')
                    ->label('Statut')
                    ->options([
                        'active' => 'Actif',
                        'ended' => 'Terminé',
                    ])
                    ->default('active')
                    ->required(),
                TextInput::make('notes')
                    ->label('Notes')
                    ->maxLength(255)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('service.name')
                    ->label('Service / Option')
                    ->weight('bold'),
                TextColumn::make('monthly_price')
                    ->label('Tarif / mois')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->alignEnd()
                    ->weight('bold'),
                TextColumn::make('start_date')
                    ->label('Début')
                    ->date('d/m/Y'),
                TextColumn::make('planned_end_date')
                    ->label('Fin')
                    ->date('d/m/Y')
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'ended' => 'gray',
                        default => 'warning',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'active' => 'Actif',
                        'ended' => 'Terminé',
                        default => $state,
                    }),
            ])
            ->headerActions([
                CreateAction::make()->label('Ajouter une option'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
