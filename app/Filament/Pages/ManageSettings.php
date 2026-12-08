<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Paramètres de l'application (table settings).
 *
 * @property-read Schema $form
 */
class ManageSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Paramètres';

    protected static ?string $title = 'Paramètres';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole(Role::Manager);
    }

    public function mount(): void
    {
        $values = collect(Setting::DEFAULTS)
            ->except('business_name')
            ->mapWithKeys(fn (string $default, string $name): array => [$name => Setting::valueOf($name)]);
        $values['billing_prorata'] = $values['billing_prorata'] ? '1' : '0';

        $this->form->fill($values->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Affichage')
                    ->description('Le nom, le logo et les coordonnées se saisissent sur la page « Identité et site public ».')
                    ->columns(2)
                    ->schema([
                        TextInput::make('currency')->label('Devise')->helperText('Libellé affiché après les montants : DT, DA, DH, €…')->required()->maxLength(10),
                    ]),
                Section::make('Locations longue durée (loyer mensuel)')
                    ->columns(2)
                    ->schema([
                        TextInput::make('invoice_due_day')
                            ->label('Jour d\'échéance des loyers')
                            ->helperText('Jour du mois (1 à 28) : le loyer doit être payé ce jour-là.')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(28)
                            ->required(),
                        Radio::make('billing_prorata')
                            ->label('Premier et dernier mois')
                            ->options([
                                '1' => 'Au prorata des jours',
                                '0' => 'Mois entier',
                            ])
                            ->descriptions([
                                '1' => 'Entrée ou sortie en cours de mois : seuls les jours d\'occupation sont facturés.',
                                '0' => 'Le mois est dû en entier dès qu\'un jour est occupé à partir du jour où il commence.',
                            ])
                            ->live()
                            ->required(),
                        TextInput::make('billing_month_start_day')
                            ->label('Le mois de facturation commence le')
                            ->helperText(fn ($get): string => 'Jour 1 à 28. Exemple avec le '.((int) $get('billing_month_start_day') ?: 1).' : un locataire encore présent ce jour-là (ou entré après) doit le mois entier ; sorti avant, il ne doit rien pour ce mois.')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(28)
                            ->prefix('jour')
                            ->live(onBlur: true)
                            ->visible(fn ($get): bool => (string) $get('billing_prorata') === '0')
                            ->required(fn ($get): bool => (string) $get('billing_prorata') === '0'),
                    ]),
                Section::make('Locations courte durée (à la journée)')
                    ->columns(2)
                    ->schema([
                        TextInput::make('booking_due_days')
                            ->label('Délai de paiement')
                            ->helperText('Nombre de jours après le début de la location ; 0 = à payer le jour de la remise des clés.')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(90)
                            ->suffix('jours')
                            ->required(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label('Enregistrer')->submit('save'),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $data['billing_prorata'] = (string) $data['billing_prorata'] === '1' ? '1' : '0';

        foreach ($data as $name => $value) {
            Setting::put($name, (string) $value);
        }

        ActivityLog::record('settings.update', null, $data);
        Notification::make()->success()->title('Paramètres enregistrés.')->send();
    }
}
