<?php

namespace App\Filament\Pages;

use App\Actions\Access\AssignAccessIdentity;
use App\Actions\Access\ResolveAccessStatus;
use App\Actions\Access\RestoreAccess;
use App\Actions\Access\SuspendAccess;
use App\Actions\Access\SyncAccessRights;
use App\Enums\AccessStatus;
use App\Enums\StayStatus;
use App\Enums\StudentStatus;
use App\Exceptions\AccessRuleException;
use App\Filament\Actions\AccessActions;
use App\Filament\Resources\Students\StudentResource;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\AccessLog;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Student;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Qui peut passer les pointeuses : ID pointeuse et badge de chaque résident, autorisé ou bloqué, et pourquoi.
 */
class AccessAuthorizations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Contrôle d\'accès';

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Autorisations';

    protected static ?string $title = 'Autorisations d\'accès';

    protected static ?string $slug = 'autorisations-acces';

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', AccessIdentity::class);
    }

    public static function getNavigationBadge(): ?string
    {
        $missing = self::housedWithoutIdentity()->count();

        return $missing > 0 ? (string) $missing : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Résidents sans ID pointeuse';
    }

    public function getSubheading(): string
    {
        return (bool) Setting::valueOf('block_access_if_unpaid')
            ? 'Un résident est bloqué s\'il a un loyer impayé après le '.Invoice::blockDay().' du mois, s\'il est suspendu ou s\'il n\'a plus de lit.'
            : 'Le blocage pour impayé est désactivé dans les paramètres : seuls les suspendus et les non-hébergés sont bloqués.';
    }

    protected function getHeaderActions(): array
    {
        return [
            AccessActions::lastAgentReport(fn (): ?AccessDevice => AccessActions::latestReportingGateway(), 'lastAgentReport'),
            Action::make('assignMissing')
                ->label('Attribuer les ID manquants')
                ->icon('heroicon-o-finger-print')
                ->requiresConfirmation()
                ->modalDescription('Donne un ID pointeuse (numéros qui se suivent à partir de '.AccessIdentity::FIRST_PIN.') à chaque résident qui n\'en a pas.')
                ->visible(fn (): bool => self::housedWithoutIdentity()->exists())
                ->authorize(fn (): bool => auth()->user()->can('create', AccessIdentity::class))
                ->action(function (): void {
                    $students = self::housedWithoutIdentity()->orderBy('last_name')->get();
                    foreach ($students as $student) {
                        app(AssignAccessIdentity::class)->handle($student);
                    }
                    Notification::make()->success()->title("{$students->count()} ID pointeuse attribué(s).")->send();
                }),
            Action::make('syncNow')
                ->label('Synchroniser les pointeuses')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->authorize(fn (): bool => auth()->user()->can('create', AccessIdentity::class))
                ->action(function (): void {
                    $count = app(SyncAccessRights::class)->handle();
                    Notification::make()->success()
                        ->title($count > 0 ? "{$count} commande(s) mise(s) en file." : 'Les pointeuses sont déjà à jour.')
                        ->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Student::query()
                ->where(fn (Builder $q) => $q->where('status', StudentStatus::Active)->orWhereHas('accessIdentity'))
                ->with(['accessIdentity', 'activeStay.bed.room.building'])
                ->withAccessFacts()
                ->addSelect(['last_access_at' => AccessLog::query()
                    ->selectRaw('MAX(occurred_at)')
                    ->where('granted', true)
                    ->where('holder_type', (new Student)->getMorphClass())
                    ->whereColumn('holder_id', 'students.id')]))
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')
                    ->label('Résident')
                    ->formatStateUsing(fn (Student $record): string => $record->full_name)
                    ->description(fn (Student $record): string => $record->activeStay?->bed->display_name ?? 'Sans lit')
                    ->url(fn (Student $record): string => StudentResource::getUrl('view', ['record' => $record]))
                    ->searchable(['first_name', 'last_name'])
                    ->sortable(),
                TextColumn::make('accessIdentity.pin')
                    ->label('ID pointeuse')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->placeholder('—')
                    ->searchable(),
                TextColumn::make('accessIdentity.card_number')
                    ->label('Badge')
                    ->fontFamily('mono')
                    ->placeholder('—'),
                TextColumn::make('access')
                    ->label('Accès')
                    ->badge()
                    ->state(fn (Student $record): AccessStatus => app(ResolveAccessStatus::class)->handle($record))
                    ->description(fn (Student $record): ?string => $record->accessIdentity?->suspended_reason),
                TextColumn::make('sync')
                    ->label('Pointeuses')
                    ->badge()
                    ->state(fn (Student $record): ?string => $this->syncLabel($record))
                    ->color(fn (?string $state): string => match ($state) {
                        'À jour' => 'success',
                        'Envoi en cours' => 'info',
                        default => 'warning',
                    })
                    ->placeholder('—'),
                TextColumn::make('last_access_at')
                    ->label('Dernier passage')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('Aucun')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('access')
                    ->label('Accès')
                    ->options(AccessStatus::class)
                    ->query(fn (Builder $query, array $data): Builder => $this->filterByStatus($query, AccessStatus::tryFrom((string) ($data['value'] ?? '')))),
            ])
            ->recordActions([
                AccessActions::assignIdentity(fn (Student $record): Student => $record),
                Action::make('suspend')
                    ->label('Suspendre')
                    ->icon('heroicon-o-no-symbol')
                    ->color('danger')
                    ->modalHeading(fn (Student $record): string => 'Suspendre l\'accès de '.$record->full_name)
                    ->modalDescription('Le résident ne pourra plus passer les pointeuses, même à jour de ses paiements.')
                    ->visible(fn (Student $record): bool => (bool) $record->accessIdentity?->is_enabled)
                    ->authorize(fn (): bool => auth()->user()->can('create', AccessIdentity::class))
                    ->schema([
                        TextInput::make('reason')->label('Motif')->placeholder('Badge perdu, sanction disciplinaire…')->required()->maxLength(255),
                    ])
                    ->action(function (array $data, Student $record, Action $action): void {
                        self::run($action, fn () => app(SuspendAccess::class)->handle($record, $data['reason']), 'Accès suspendu.');
                    }),
                Action::make('restore')
                    ->label('Rétablir')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (Student $record): bool => $record->accessIdentity !== null && ! $record->accessIdentity->is_enabled)
                    ->authorize(fn (): bool => auth()->user()->can('create', AccessIdentity::class))
                    ->action(function (Student $record): void {
                        app(RestoreAccess::class)->handle($record);
                        Notification::make()->success()->title('Suspension levée.')->send();
                    }),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    /**
     * @return Builder<Student>
     */
    private static function housedWithoutIdentity(): Builder
    {
        return Student::query()
            ->where('status', StudentStatus::Active)
            ->whereHas('stays', fn (Builder $q) => $q->where('status', StayStatus::Active))
            ->doesntHave('accessIdentity');
    }

    /**
     * Même ordre de règles que ResolveAccessStatus, traduit en requête.
     *
     * @param  Builder<Student>  $query
     * @return Builder<Student>
     */
    private function filterByStatus(Builder $query, ?AccessStatus $status): Builder
    {
        if ($status === null) {
            return $query;
        }

        $active = fn (Builder $q) => $q->where('status', StudentStatus::Active);
        $enabled = fn (Builder $q) => $q->whereHas('accessIdentity', fn (Builder $i) => $i->where('is_enabled', true));
        $housed = fn (Builder $q) => $q->whereHas('stays', fn (Builder $s) => $s->where('status', StayStatus::Active));
        $blockingDebt = (bool) Setting::valueOf('block_access_if_unpaid')
            ? fn (Builder $q) => $q->whereHas('invoices', fn (Builder $i) => $i->toBlock())
            : fn (Builder $q) => $q->whereRaw('1 = 0');

        return match ($status) {
            AccessStatus::Archived => $query->where('status', StudentStatus::Archived),
            AccessStatus::NoIdentity => $active($query)->doesntHave('accessIdentity'),
            AccessStatus::Suspended => $active($query)->whereHas('accessIdentity', fn (Builder $i) => $i->where('is_enabled', false)),
            AccessStatus::NotHoused => $enabled($active($query))->whereDoesntHave('stays', fn (Builder $s) => $s->where('status', StayStatus::Active)),
            AccessStatus::Unpaid => $blockingDebt($housed($enabled($active($query)))),
            AccessStatus::Authorized => $housed($enabled($active($query)))->whereNot(fn (Builder $q) => $blockingDebt($q)),
        };
    }

    private function syncLabel(Student $record): ?string
    {
        $identity = $record->accessIdentity;
        if ($identity === null) {
            return null;
        }
        $authorized = app(ResolveAccessStatus::class)->handle($record)->isAuthorized();

        return match (true) {
            $identity->device_authorized !== $authorized => 'À synchroniser',
            $identity->synced_at === null => 'Envoi en cours',
            default => 'À jour',
        };
    }

    private static function run(Action $action, Closure $operation, string $successMessage): void
    {
        try {
            $operation();
        } catch (AccessRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title($successMessage)->send();
    }
}
