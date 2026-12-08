<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Setting;
use App\Support\FoyerProfile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

/**
 * Identité du foyer (mentions légales, coordonnées, logo) et contenu du site public.
 *
 * @property-read Schema $form
 */
class ManageFoyerProfile extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Administration';

    protected static ?int $navigationSort = 15;

    protected static ?string $navigationLabel = 'Identité du foyer';

    protected static ?string $title = 'Identité du foyer et site public';

    protected static ?string $slug = 'identite-du-foyer';

    /**
     * Fichiers téléversés : remplacés ou retirés, ils sont supprimés du disque à l'enregistrement.
     */
    private const MEDIA_FIELDS = ['foyer_logo', 'site_hero_image'];

    private const TOGGLES = ['site_enabled', 'site_show_prices', 'site_show_availability'];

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
        $values = collect(FoyerProfile::FIELDS)->mapWithKeys(fn (string $default, string $name): array => [$name => FoyerProfile::value($name)]);

        foreach (self::TOGGLES as $toggle) {
            $values[$toggle] = $values[$toggle] === '1';
        }

        foreach (self::MEDIA_FIELDS as $field) {
            $values[$field] = filled($values[$field]) ? $values[$field] : null;
        }

        $this->form->fill([
            ...$values->all(),
            'foyer_name' => FoyerProfile::name(),
            'site_services' => FoyerProfile::services(),
            'site_gallery' => FoyerProfile::galleryPaths(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()
                    ->persistTabInQueryString()
                    ->tabs([
                        Tab::make('Identité')
                            ->icon(Heroicon::OutlinedIdentification)
                            ->columns(2)
                            ->schema([
                                TextInput::make('foyer_name')->label('Nom du foyer')->helperText('Affiché dans le back-office, sur les reçus, les contrats et le site.')->required()->maxLength(100),
                                TextInput::make('foyer_legal_name')->label('Raison sociale')->placeholder('STE Atlas Foyer SARL')->helperText('Partie « propriétaire » du contrat. Vide : le nom du foyer.')->maxLength(150),
                                TextInput::make('foyer_manager_name')->label('Gérant')->placeholder('M. Kanane Ouadhane')->maxLength(150),
                                TextInput::make('foyer_manager_title')->label('Qualité du gérant')->placeholder('gérant légal')->maxLength(100),
                                TextInput::make('foyer_tax_id')->label('Matricule fiscal')->maxLength(50),
                                TextInput::make('foyer_trade_register')->label('Registre de commerce')->maxLength(50),
                                self::imageUpload('foyer_logo')
                                    ->label('Logo')
                                    ->helperText('PNG, JPEG, WebP ou SVG, 2 Mo au maximum. Affiché sur le site, les contrats, les reçus et le back-office.')
                                    ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/webp', 'image/svg+xml'])
                                    ->columnSpanFull(),
                            ]),
                        Tab::make('Coordonnées')
                            ->icon(Heroicon::OutlinedMapPin)
                            ->columns(2)
                            ->schema([
                                TextInput::make('foyer_address')->label('Adresse')->placeholder('Route de Mateur km 7')->maxLength(255)->columnSpanFull(),
                                TextInput::make('foyer_postal_code')->label('Code postal')->maxLength(10),
                                TextInput::make('foyer_city')->label('Ville')->placeholder('Manouba')->maxLength(100),
                                TextInput::make('foyer_phone')->label('Téléphone')->tel()->maxLength(30),
                                TextInput::make('foyer_phone_alt')->label('Second téléphone')->tel()->maxLength(30),
                                TextInput::make('foyer_email')->label('Email')->email()->maxLength(150),
                                TextInput::make('foyer_website')->label('Site web')->url()->maxLength(255),
                                TextInput::make('site_opening_hours')->label('Horaires de l\'accueil')->placeholder('Du lundi au samedi, 8 h – 18 h')->maxLength(150),
                                TextInput::make('site_map_url')->label('Lien Google Maps')->url()->maxLength(500),
                                TextInput::make('site_whatsapp')->label('WhatsApp')->tel()->placeholder('+216 …')->maxLength(30),
                                TextInput::make('site_facebook')->label('Page Facebook')->url()->maxLength(255),
                                TextInput::make('site_instagram')->label('Compte Instagram')->url()->maxLength(255),
                            ]),
                        Tab::make('Site public')
                            ->icon(Heroicon::OutlinedGlobeAlt)
                            ->schema([
                                Grid::make(3)->schema([
                                    Toggle::make('site_enabled')->label('Site public en ligne')->helperText('Désactivé : l\'adresse du site mène à l\'espace résident s\'il est ouvert, sinon à la connexion du personnel.')->inline(false),
                                    Toggle::make('site_show_prices')->label('Afficher les loyers')->inline(false),
                                    Toggle::make('site_show_availability')->label('Afficher les places libres')->inline(false),
                                ]),
                                Section::make('Accueil')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('site_tagline')->label('Accroche')->maxLength(100),
                                        ColorPicker::make('site_primary_color')->label('Couleur principale')->regex('/^#[0-9a-fA-F]{6}$/')->required(),
                                        TextInput::make('site_hero_title')->label('Titre principal')->required()->maxLength(120)->columnSpanFull(),
                                        Textarea::make('site_hero_text')->label('Texte d\'introduction')->rows(2)->maxLength(400)->columnSpanFull(),
                                        self::imageUpload('site_hero_image')
                                            ->label('Photo principale')
                                            ->helperText('Format paysage conseillé, 4 Mo au maximum.')
                                            ->maxSize(4096)
                                            ->columnSpanFull(),
                                    ]),
                                Textarea::make('site_about')->label('Présentation du foyer')->helperText('Section « Le foyer ». Un paragraphe par ligne.')->rows(5)->maxLength(3000),
                                Repeater::make('site_services')
                                    ->label('Services')
                                    ->schema([
                                        TextInput::make('title')->label('Service')->required()->maxLength(60),
                                        TextInput::make('description')->label('Description')->maxLength(160),
                                    ])
                                    ->columns(2)
                                    ->maxItems(12)
                                    ->reorderable()
                                    ->collapsible()
                                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                                    ->addActionLabel('Ajouter un service'),
                                self::imageUpload('site_gallery')
                                    ->label('Galerie photos')
                                    ->helperText('Jusqu\'à 9 photos, 4 Mo chacune.')
                                    ->multiple()
                                    ->reorderable()
                                    ->panelLayout('grid')
                                    ->maxFiles(9)
                                    ->maxSize(4096),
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
            Action::make('viewSite')->label('Voir le site')->color('gray')->icon('heroicon-o-arrow-top-right-on-square')->url(route('home'), shouldOpenInNewTab: true),
        ];
    }

    public function save(): void
    {
        $previousMedia = $this->storedMedia();
        $data = $this->form->getState();

        foreach (array_keys(FoyerProfile::FIELDS) as $name) {
            $value = $data[$name] ?? null;
            Setting::put($name, in_array($name, self::TOGGLES, true) ? ($value ? '1' : '0') : (string) $value);
        }

        Setting::put('foyer_name', $data['foyer_name']);
        Setting::putList('site_services', $data['site_services'] ?? []);
        Setting::putList('site_gallery', $data['site_gallery'] ?? []);

        foreach (array_diff($previousMedia, $this->storedMedia()) as $removed) {
            Storage::disk('public')->delete($removed);
        }

        ActivityLog::record('settings.update', null, ['fields' => array_keys($data)]);
        Notification::make()->success()->title('Identité du foyer enregistrée.')->send();
    }

    /**
     * Téléversement d'image vers le dossier site, prévisualisé par la route site.media
     * (fonctionne sans le lien symbolique public/storage).
     */
    private static function imageUpload(string $name): FileUpload
    {
        return FileUpload::make($name)
            ->image()
            ->disk('public')
            ->directory(FoyerProfile::MEDIA_DIRECTORY)
            ->visibility('public')
            ->maxSize(2048)
            ->getUploadedFileUsing(function (FileUpload $component, string $file, string|array|null $storedFileNames): ?array {
                $uploaded = $component->getUploadedFile($file, $storedFileNames);

                return $uploaded === null ? null : [...$uploaded, 'url' => FoyerProfile::mediaUrl($file) ?? $uploaded['url']];
            });
    }

    /**
     * @return list<string>
     */
    private function storedMedia(): array
    {
        return array_values(array_filter([
            ...array_map(fn (string $field): string => FoyerProfile::value($field), self::MEDIA_FIELDS),
            ...FoyerProfile::galleryPaths(),
        ]));
    }
}
