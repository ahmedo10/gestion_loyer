<?php

namespace App\Filament\Resources\Leases\RelationManagers;

use App\Actions\Billing\InvoiceBooking;
use App\Enums\LeaseKind;
use App\Models\ChargeType;
use App\Models\Lease;
use App\Models\LeaseCharge;
use App\Support\Money;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Charges et services facturés avec le loyer : chaque mois en longue durée, une fois en courte durée.
 * Une modification sur une courte durée recalcule sa facture.
 */
class ChargesRelationManager extends RelationManager
{
    protected static string $relationship = 'charges';

    protected static ?string $title = 'Charges et services';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('charge_type_id')
                    ->label('Charge / service')
                    ->options(fn (): array => ChargeType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->required()
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set): void {
                        if ($state && ($chargeType = ChargeType::find($state))) {
                            $set('amount', $chargeType->default_amount);
                        }
                    }),
                TextInput::make('amount')
                    ->label(fn (): string => $this->isShortTerm() ? 'Montant (forfait)' : 'Montant par mois')
                    ->required()
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(Money::MAX_INVOICE_LINE)
                    ->suffix(Money::currency()),
                DatePicker::make('start_date')
                    ->label('À partir du')
                    ->required()
                    ->default(fn (): string => $this->getOwnerRecord()->start_date->toDateString()),
                DatePicker::make('end_date')
                    ->label('Jusqu\'au')
                    ->visible(fn (): bool => ! $this->isShortTerm()),
                Select::make('status')
                    ->label('Statut')
                    ->options(['active' => 'Facturée', 'ended' => 'Arrêtée'])
                    ->default('active')
                    ->required(),
                TextInput::make('notes')
                    ->label('Remarques')
                    ->maxLength(255)
                    ->columnSpanFull(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('chargeType'))
            ->columns([
                TextColumn::make('chargeType.name')
                    ->label('Charge / service')
                    ->weight('bold'),
                TextColumn::make('amount')
                    ->label(fn (): string => $this->isShortTerm() ? 'Forfait' : 'Par mois')
                    ->formatStateUsing(fn ($state): ?string => Money::format($state))
                    ->alignEnd(),
                TextColumn::make('start_date')
                    ->label('Début')
                    ->date('d/m/Y'),
                TextColumn::make('end_date')
                    ->label('Fin')
                    ->date('d/m/Y')
                    ->placeholder('—'),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => $state === 'active' ? 'Facturée' : 'Arrêtée')
                    ->color(fn (string $state): string => $state === 'active' ? 'success' : 'gray'),
            ])
            ->headerActions([
                CreateAction::make()->label('Ajouter une charge')->after(fn () => $this->rebillBooking()),
            ])
            ->recordActions([
                EditAction::make()->after(fn () => $this->rebillBooking()),
                DeleteAction::make()->after(fn () => $this->rebillBooking()),
            ]);
    }

    private function isShortTerm(): bool
    {
        return $this->getOwnerRecord()->kind === LeaseKind::ShortTerm;
    }

    /**
     * Une courte durée intègre ses charges dans sa facture unique : on la recalcule.
     */
    private function rebillBooking(): void
    {
        /** @var Lease $lease */
        $lease = $this->getOwnerRecord();
        if ($lease->kind === LeaseKind::ShortTerm) {
            app(InvoiceBooking::class)->handle($lease);
        }
    }
}
