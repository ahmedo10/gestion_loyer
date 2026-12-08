<?php

namespace App\Filament\Pages;

use App\Enums\ContractArticleScope;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\ContractTemplate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Modèle du contrat de location : parties, articles et formule finale, avec des variables remplacées à l'impression.
 *
 * @property-read Schema $form
 */
class ManageContract extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 16;

    protected static ?string $navigationLabel = 'Modèle de contrat';

    protected static ?string $title = 'Modèle de contrat de location';

    protected static ?string $slug = 'modele-de-contrat';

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
        $values = collect(ContractTemplate::FIELDS)->mapWithKeys(fn (string $default, string $name): array => [$name => ContractTemplate::value($name)]);
        $values['contract_show_logo'] = $values['contract_show_logo'] === '1';

        $articles = array_map(fn (array $article): array => ['applies_to' => ContractArticleScope::All->value, ...$article], ContractTemplate::articles());

        $this->form->fill([...$values->all(), 'contract_articles' => $articles]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(3)
            ->components([
                Section::make('Contenu du contrat')
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('contract_title')->label('Titre')->required()->maxLength(120),
                        Textarea::make('contract_parties')->label('Entre les soussignés')->helperText('Identification du propriétaire et du locataire.')->rows(6)->required()->maxLength(3000),
                        TextInput::make('contract_preamble')->label('Phrase d\'introduction des articles')->maxLength(200),
                        Repeater::make('contract_articles')
                            ->label('Articles')
                            ->helperText('Numérotés automatiquement dans l\'ordre de la liste.')
                            ->schema([
                                TextInput::make('title')->label('Titre de l\'article')->required()->maxLength(120),
                                Select::make('applies_to')
                                    ->label('Figure dans')
                                    ->options(ContractArticleScope::class)
                                    ->default(ContractArticleScope::All->value)
                                    ->selectablePlaceholder(false)
                                    ->required(),
                                Textarea::make('body')->label('Texte')->rows(4)->required()->maxLength(4000),
                            ])
                            ->minItems(1)
                            ->maxItems(30)
                            ->reorderable()
                            ->collapsible()
                            ->cloneable()
                            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                            ->addActionLabel('Ajouter un article'),
                        Textarea::make('contract_closing')->label('Formule finale')->rows(2)->maxLength(500),
                    ]),
                Section::make('Mise en page')
                    ->columnSpan(1)
                    ->schema([
                        TextInput::make('contract_city')->label('Ville de signature')->helperText('Vide : la ville du bailleur.')->maxLength(100),
                        TextInput::make('contract_owner_label')->label('Signature de gauche')->required()->maxLength(60),
                        TextInput::make('contract_tenant_label')->label('Signature de droite')->required()->maxLength(60),
                        TextInput::make('contract_guarantor_label')->label('Signature du garant')->helperText('Affichée quand le locataire a un garant.')->required()->maxLength(60),
                        Toggle::make('contract_show_logo')->label('Afficher le logo'),
                        Textarea::make('contract_footer')->label('Pied de page')->helperText('Vide : coordonnées et matricule fiscal du bailleur.')->rows(3)->maxLength(500),
                        Section::make('Variables disponibles')
                            ->description('À écrire avec les accolades, par exemple {locataire.nom}. Une variable vide s\'imprime en pointillés.')
                            ->collapsible()
                            ->schema([
                                Text::make(new HtmlString(collect(ContractTemplate::VARIABLES)
                                    ->map(fn (string $label, string $name): string => '<div style="padding:.125rem 0"><code>{'.e($name).'}</code> <span style="color:var(--gray-500)">'.e($label).'</span></div>')
                                    ->join(''))),
                            ]),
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

    protected function getHeaderActions(): array
    {
        return [
            Action::make('preview')->label('Aperçu avec un exemple')->color('gray')->icon('heroicon-o-eye')->url(route('contracts.preview'), shouldOpenInNewTab: true),
            Action::make('restoreDefaults')
                ->label('Rétablir le modèle standard')
                ->color('gray')
                ->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()
                ->modalDescription('Le texte actuel du contrat est remplacé par le modèle standard.')
                ->action(fn () => $this->restoreDefaults()),
        ];
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $data['contract_show_logo'] = $data['contract_show_logo'] ? '1' : '0';

        foreach (array_keys(ContractTemplate::FIELDS) as $name) {
            Setting::put($name, (string) ($data[$name] ?? ''));
        }
        Setting::putList('contract_articles', $data['contract_articles']);

        ActivityLog::record('settings.update', null, ['fields' => array_keys($data)]);
        Notification::make()->success()->title('Modèle de contrat enregistré.')->send();
    }

    private function restoreDefaults(): void
    {
        $this->form->fill([
            ...ContractTemplate::FIELDS,
            'contract_show_logo' => true,
            'contract_articles' => ContractTemplate::DEFAULT_ARTICLES,
        ]);

        $this->save();
    }
}
