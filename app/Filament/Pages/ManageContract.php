<?php

namespace App\Filament\Pages;

use App\Enums\ContractArticleScope;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\ContractTemplate;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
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
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Modèle bilingue (français / arabe) du contrat de location : parties, articles et formule finale, avec des variables remplacées à l'impression.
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
        $values = collect([...ContractTemplate::FIELDS, ...ContractTemplate::FIELDS_AR])->mapWithKeys(fn (string $default, string $name): array => [$name => ContractTemplate::value($name)]);
        $values['contract_show_logo'] = $values['contract_show_logo'] === '1';

        $articles = array_map(fn (array $article): array => ['applies_to' => ContractArticleScope::All->value, 'title_ar' => '', 'body_ar' => '', ...$article], ContractTemplate::articles());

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
                        Tabs::make('languages')->tabs([
                            Tab::make('Français')->schema([
                                TextInput::make('contract_title')->label('Titre')->required()->maxLength(120),
                                Textarea::make('contract_parties')->label('Entre les soussignés')->helperText('Identification du propriétaire et du locataire.')->rows(6)->required()->maxLength(3000),
                                TextInput::make('contract_preamble')->label('Phrase d\'introduction des articles')->maxLength(200),
                                Textarea::make('contract_closing')->label('Formule finale')->rows(2)->maxLength(500),
                            ]),
                            Tab::make('العربية (arabe)')->schema([
                                TextInput::make('contract_title_ar')->label('Titre')->extraInputAttributes(['dir' => 'rtl'])->required()->maxLength(120),
                                Textarea::make('contract_parties_ar')->label('Entre les soussignés')->extraInputAttributes(['dir' => 'rtl'])->rows(6)->required()->maxLength(3000),
                                TextInput::make('contract_preamble_ar')->label('Phrase d\'introduction des articles')->extraInputAttributes(['dir' => 'rtl'])->maxLength(200),
                                Textarea::make('contract_closing_ar')->label('Formule finale')->extraInputAttributes(['dir' => 'rtl'])->rows(2)->maxLength(500),
                            ]),
                        ]),
                        Repeater::make('contract_articles')
                            ->label('Articles')
                            ->helperText('Numérotés automatiquement dans l\'ordre de la liste. Sans texte arabe, l\'article s\'imprime en français dans le contrat arabe.')
                            ->columns(2)
                            ->schema([
                                TextInput::make('title')->label('Titre (français)')->required()->maxLength(120),
                                TextInput::make('title_ar')->label('Titre (arabe)')->extraInputAttributes(['dir' => 'rtl'])->maxLength(120),
                                Textarea::make('body')->label('Texte (français)')->rows(5)->required()->maxLength(4000),
                                Textarea::make('body_ar')->label('Texte (arabe)')->extraInputAttributes(['dir' => 'rtl'])->rows(5)->maxLength(4000),
                                Select::make('applies_to')
                                    ->label('Figure dans')
                                    ->options(ContractArticleScope::class)
                                    ->default(ContractArticleScope::All->value)
                                    ->selectablePlaceholder(false)
                                    ->required(),
                            ])
                            ->minItems(1)
                            ->maxItems(30)
                            ->reorderable()
                            ->collapsible()
                            ->collapsed()
                            ->cloneable()
                            ->itemLabel(fn (array $state): ?string => collect([$state['title'] ?? null, $state['title_ar'] ?? null])->filter()->join(' · ') ?: null)
                            ->addActionLabel('Ajouter un article'),
                    ]),
                Section::make('Mise en page')
                    ->columnSpan(1)
                    ->schema([
                        TextInput::make('contract_rent_increase_rate')
                            ->label('Révision annuelle du loyer')
                            ->helperText('Taux proposé pour les nouveaux contrats longue durée, appliqué à chaque date anniversaire. 0 : pas de révision.')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(50)
                            ->suffix('%')
                            ->required(),
                        TextInput::make('contract_city')->label('Ville de signature')->helperText('Vide : la ville du bailleur.')->maxLength(100),
                        TextInput::make('contract_owner_label')->label('Signature du bailleur')->required()->maxLength(60),
                        TextInput::make('contract_owner_label_ar')->label('Signature du bailleur (arabe)')->extraInputAttributes(['dir' => 'rtl'])->required()->maxLength(60),
                        TextInput::make('contract_tenant_label')->label('Signature du locataire')->required()->maxLength(60),
                        TextInput::make('contract_tenant_label_ar')->label('Signature du locataire (arabe)')->extraInputAttributes(['dir' => 'rtl'])->required()->maxLength(60),
                        TextInput::make('contract_guarantor_label')->label('Signature du garant')->helperText('Affichée quand le locataire a un garant.')->required()->maxLength(60),
                        TextInput::make('contract_guarantor_label_ar')->label('Signature du garant (arabe)')->extraInputAttributes(['dir' => 'rtl'])->required()->maxLength(60),
                        Toggle::make('contract_show_logo')->label('Afficher le logo'),
                        Textarea::make('contract_footer')->label('Pied de page')->helperText('Vide : coordonnées et matricule fiscal du bailleur.')->rows(3)->maxLength(500),
                        Textarea::make('contract_footer_ar')->label('Pied de page (arabe)')->extraInputAttributes(['dir' => 'rtl'])->rows(3)->maxLength(500),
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
            ActionGroup::make([
                Action::make('preview')->label('En français')->url(route('contracts.preview'), shouldOpenInNewTab: true),
                Action::make('previewArabic')->label('En arabe')->url(route('contracts.preview', ['lang' => 'ar']), shouldOpenInNewTab: true),
            ])->label('Aperçu avec un exemple')->icon('heroicon-o-eye')->color('gray')->button(),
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

        foreach (array_keys([...ContractTemplate::FIELDS, ...ContractTemplate::FIELDS_AR]) as $name) {
            Setting::put($name, (string) ($data[$name] ?? ''));
        }
        Setting::putList('contract_articles', array_map(fn (array $article): array => [
            'title' => (string) $article['title'],
            'title_ar' => (string) ($article['title_ar'] ?? ''),
            'applies_to' => $article['applies_to'] instanceof ContractArticleScope ? $article['applies_to']->value : (string) $article['applies_to'],
            'body' => (string) $article['body'],
            'body_ar' => (string) ($article['body_ar'] ?? ''),
        ], $data['contract_articles']));

        ActivityLog::record('settings.update', null, ['fields' => array_keys($data)]);
        Notification::make()->success()->title('Modèle de contrat enregistré.')->send();
    }

    private function restoreDefaults(): void
    {
        $this->form->fill([
            ...ContractTemplate::FIELDS,
            ...ContractTemplate::FIELDS_AR,
            'contract_show_logo' => true,
            'contract_articles' => ContractTemplate::DEFAULT_ARTICLES,
        ]);

        $this->save();
    }
}
