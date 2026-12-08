<?php

namespace App\Filament\Resources\AccessDevices;

use App\Actions\Access\SyncAccessRights;
use App\Enums\AccessDirection;
use App\Enums\DeviceCommandStatus;
use App\Enums\DevicePurpose;
use App\Filament\Actions\AccessActions;
use App\Filament\Resources\AccessDevices\Pages\ManageAccessDevices;
use App\Models\AccessDevice;
use App\Models\ActivityLog;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Pointeuses ZKTeco reliées en ADMS : configuration, état de connexion, envoi des droits.
 */
class AccessDeviceResource extends Resource
{
    protected static ?string $model = AccessDevice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'Contrôle d\'accès';

    protected static ?int $navigationSort = 30;

    protected static ?string $navigationLabel = 'Pointeuses';

    protected static ?string $modelLabel = 'pointeuse';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationBadge(): ?string
    {
        $detected = AccessDevice::query()->where('is_active', false)->whereNotNull('last_seen_at')->count();

        return $detected > 0 ? (string) $detected : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Nouvelles pointeuses à activer';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nom')
                    ->placeholder('Portail principal')
                    ->required()
                    ->maxLength(100),
                TextInput::make('serial_number')
                    ->label('Numéro de série (SN)')
                    ->helperText('Affiché dans Menu › Infos système de la pointeuse.')
                    ->required()
                    ->maxLength(50)
                    ->unique(ignoreRecord: true),
                TextInput::make('location')
                    ->label('Emplacement')
                    ->placeholder('Entrée du bloc A')
                    ->maxLength(100),
                Select::make('building_id')
                    ->label('Bâtiment')
                    ->relationship('building', 'name')
                    ->placeholder('Tous les bâtiments (Général)')
                    ->helperText('Laissez vide si la pointeuse contrôle une porte principale ou commune.')
                    ->nullable(),
                Select::make('floor')
                    ->label('Étage desservi')
                    ->options([
                        0 => 'RDC (Rez-de-chaussée)',
                        1 => '1er étage',
                        2 => '2ème étage',
                        3 => '3ème étage',
                        4 => '4ème étage',
                        5 => '5ème étage',
                        6 => '6ème étage',
                    ])
                    ->placeholder('Tous les étages (Porte principale)')
                    ->helperText('Seuls les résidents logés à cet étage recevront l\'autorisation d\'accès.')
                    ->nullable(),
                Select::make('purpose')
                    ->label('Usage')
                    ->options(DevicePurpose::class)
                    ->default(DevicePurpose::Both)
                    ->helperText('Seules les pointeuses de contrôle d\'accès reçoivent les autorisations des résidents.')
                    ->required(),
                Select::make('direction')
                    ->label('Sens des passages')
                    ->options([AccessDirection::In->value => 'Toujours une entrée', AccessDirection::Out->value => 'Toujours une sortie'])
                    ->placeholder('Selon la touche pressée sur la pointeuse')
                    ->helperText('Pour une pointeuse posée d\'un seul côté de la porte.'),
                Toggle::make('is_active')
                    ->label('Active')
                    ->helperText('Une pointeuse inactive est ignorée : ni pointages enregistrés, ni droits envoyés.')
                    ->default(true)
                    ->inline(false),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['building'])
                ->withCount(['commands as pending_commands_count' => fn (Builder $q) => $q->whereIn('status', [DeviceCommandStatus::Pending, DeviceCommandStatus::Sent])])
                ->withCount(['logs as logs_today_count' => fn (Builder $q) => $q->whereDate('occurred_at', today())]))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Pointeuse')
                    ->weight('bold')
                    ->description(fn (AccessDevice $record): ?string => $record->location)
                    ->searchable(),
                TextColumn::make('scope')
                    ->label('Périmètre')
                    ->badge()
                    ->state(fn (AccessDevice $record): string => $record->scopeLabel())
                    ->color(fn (AccessDevice $record): string => $record->isGeneralAccess() ? 'gray' : 'info'),
                TextColumn::make('state')
                    ->label('État')
                    ->badge()
                    ->state(fn (AccessDevice $record): string => match (true) {
                        ! $record->is_active => $record->last_seen_at ? 'À activer' : 'Inactive',
                        $record->isOnline() => 'En ligne',
                        default => 'Hors ligne',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'En ligne' => 'success',
                        'Hors ligne' => 'danger',
                        'À activer' => 'warning',
                        default => 'gray',
                    })
                    ->description(fn (AccessDevice $record): ?string => $record->last_seen_at ? 'vue '.$record->last_seen_at->diffForHumans() : 'jamais connectée'),
                TextColumn::make('serial_number')
                    ->label('SN')
                    ->fontFamily('mono')
                    ->description(fn (AccessDevice $record): ?string => $record->ip_address)
                    ->searchable(),
                TextColumn::make('purpose')
                    ->label('Usage')
                    ->badge()
                    ->description(fn (AccessDevice $record): string => match ($record->direction) {
                        AccessDirection::In => 'Entrées uniquement',
                        AccessDirection::Out => 'Sorties uniquement',
                        default => 'Sens selon la touche',
                    }),
                TextColumn::make('logs_today_count')
                    ->label('Passages aujourd\'hui')
                    ->numeric()
                    ->alignCenter(),
                TextColumn::make('pending_commands_count')
                    ->label('Commandes en attente')
                    ->numeric()
                    ->alignCenter()
                    ->color(fn (int $state): ?string => $state > 0 ? 'warning' : null),
            ])
            ->recordActions([
                Action::make('activate')
                    ->label('Activer')
                    ->icon('heroicon-o-power')
                    ->color('success')
                    ->requiresConfirmation()
                    ->modalDescription('La pointeuse enregistrera les passages et recevra les autorisations de tous les résidents.')
                    ->visible(fn (AccessDevice $record): bool => ! $record->is_active)
                    ->authorize(fn (AccessDevice $record): bool => auth()->user()->can('update', $record))
                    ->action(function (AccessDevice $record): void {
                        $record->update(['is_active' => true]);
                        ActivityLog::record('access_device.activate', $record);
                        $count = in_array($record->purpose, [DevicePurpose::Access, DevicePurpose::Both], true)
                            ? app(SyncAccessRights::class)->handle(force: true, onlyDevice: $record)
                            : 0;
                        Notification::make()->success()->title("Pointeuse activée : {$count} autorisation(s) envoyée(s).")->send();
                    }),
                Action::make('resync')
                    ->label('Renvoyer les droits')
                    ->icon('heroicon-o-arrow-path')
                    ->color('gray')
                    ->requiresConfirmation()
                    ->modalDescription('Renvoie à cette pointeuse la liste complète des résidents autorisés et retire les autres. À utiliser après une réinitialisation de la pointeuse.')
                    ->visible(fn (AccessDevice $record): bool => $record->is_active && $record->purpose !== DevicePurpose::Attendance)
                    ->authorize(fn (AccessDevice $record): bool => auth()->user()->can('update', $record))
                    ->action(function (AccessDevice $record): void {
                        $count = app(SyncAccessRights::class)->handle(force: true, onlyDevice: $record);
                        Notification::make()->success()->title("{$count} commande(s) mise(s) en file.")->body('La pointeuse les exécutera à sa prochaine connexion.')->send();
                    }),
                AccessActions::lastAgentReport(fn (AccessDevice $record): AccessDevice => $record),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAccessDevices::route('/'),
        ];
    }
}
