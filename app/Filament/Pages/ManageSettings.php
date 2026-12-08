<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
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
 * Paramètres du foyer (table settings).
 *
 * @property-read Schema $form
 */
class ManageSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Paramètres';

    protected static ?string $title = 'Paramètres du foyer';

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
        $values = collect(Setting::DEFAULTS)->mapWithKeys(fn (string $default, string $name): array => [$name => Setting::valueOf($name)]);
        $values['block_access_if_unpaid'] = (bool) $values['block_access_if_unpaid'];
        $values['billing_prorata'] = $values['billing_prorata'] ? '1' : '0';
        $values['student_space_enabled'] = (bool) $values['student_space_enabled'];

        $this->form->fill($values->all());
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Affichage')
                    ->description('Le nom, le logo et les coordonnées du foyer se saisissent sur la page « Identité du foyer ».')
                    ->columns(2)
                    ->schema([
                        TextInput::make('currency')->label('Devise')->helperText('Libellé affiché après les montants : DT, DA, DH, €…')->required()->maxLength(10),
                    ]),
                Section::make('Espace résident')
                    ->schema([
                        Toggle::make('student_space_enabled')
                            ->label('Espace résident ouvert')
                            ->helperText('Fermé : les résidents ne peuvent pas se connecter (paiements, reçus, contrat, signalements) et le site public ne propose pas l\'espace résident. Les mots de passe déjà définis sont conservés pour l\'ouverture.')
                            ->inline(false),
                    ]),
                Section::make('Hébergement et facturation')
                    ->columns(2)
                    ->schema([
                        TextInput::make('default_deposit')->label('Caution par défaut')->numeric()->minValue(0)->maxValue(Money::MAX_DEPOSIT)->suffix(Money::currency())->required(),
                        TextInput::make('meal_monthly_fee')->label('Supplément repas mensuel')->numeric()->minValue(0)->maxValue(Money::MAX_MEAL_FEE)->suffix(Money::currency())->required(),
                        TextInput::make('invoice_due_day')->label('Jour d\'échéance des loyers')->helperText('Jour du mois (1 à 28) : le loyer doit être payé ce jour-là.')->integer()->minValue(1)->maxValue(28)->required(),
                        TextInput::make('unpaid_block_day')->label('Jour de blocage des impayés')->helperText('Après ce jour, un loyer du mois non soldé passe en alerte « À bloquer ».')->integer()->minValue(1)->maxValue(28)->gt('invoice_due_day')->validationMessages(['gt' => 'Le jour de blocage doit suivre le jour d\'échéance.'])->required(),
                        Radio::make('billing_prorata')
                            ->label('Mode de calcul des loyers')
                            ->options([
                                '1' => 'Par jour',
                                '0' => 'Par mois',
                            ])
                            ->descriptions([
                                '1' => 'Arrivée ou départ en cours de mois : seules les nuits passées sont facturées.',
                                '0' => 'Le mois est dû en entier dès qu\'une nuit est passée à partir du jour où il commence.',
                            ])
                            ->live()
                            ->required(),
                        TextInput::make('billing_month_start_day')
                            ->label('Le mois de facturation commence le')
                            ->helperText(fn ($get): string => 'Jour 1 à 28. Exemple avec le '.((int) $get('billing_month_start_day') ?: 1).' : un résident encore présent ce jour-là (ou arrivé après) doit le mois entier ; parti avant, il ne doit rien pour ce mois.')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(28)
                            ->prefix('jour')
                            ->live(onBlur: true)
                            ->visible(fn ($get): bool => (string) $get('billing_prorata') === '0')
                            ->required(fn ($get): bool => (string) $get('billing_prorata') === '0'),
                    ]),
                Section::make('Accès')
                    ->columns(2)
                    ->schema([
                        TimePicker::make('curfew_time')->label('Heure de couvre-feu')->seconds(false)->required(),
                        Toggle::make('block_access_if_unpaid')->label('Bloquer le badge en cas d\'impayé')->helperText('À partir du jour de blocage, le résident est retiré des pointeuses jusqu\'à son paiement.')->inline(false),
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
        $data['block_access_if_unpaid'] = $data['block_access_if_unpaid'] ? '1' : '0';
        $data['billing_prorata'] = (string) $data['billing_prorata'] === '1' ? '1' : '0';
        $data['student_space_enabled'] = $data['student_space_enabled'] ? '1' : '0';

        foreach ($data as $name => $value) {
            Setting::put($name, (string) $value);
        }

        ActivityLog::record('settings.update', null, $data);
        Notification::make()->success()->title('Paramètres enregistrés.')->send();
    }
}
