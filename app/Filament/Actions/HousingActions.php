<?php

namespace App\Filament\Actions;

use App\Actions\Housing\ArchiveStudent;
use App\Actions\Housing\CancelStayRequest;
use App\Actions\Housing\CheckInStudent;
use App\Actions\Housing\CheckOutStay;
use App\Actions\Housing\RestoreStudent;
use App\Actions\Housing\TransferStay;
use App\Enums\StayStatus;
use App\Enums\StudentStatus;
use App\Exceptions\HousingRuleException;
use App\Models\Bed;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Actions Filament des transitions d'hébergement, utilisables depuis un lit, un résident ou un séjour.
 * Chaque action délègue à la classe métier correspondante (App\Actions\Housing).
 */
class HousingActions
{
    /**
     * Installer un résident : depuis un lit libre (on choisit le résident),
     * ou depuis un résident / une demande (on choisit le lit).
     *
     * @param  Closure(Model): ?Student  $resolveStudent  résident imposé par l'enregistrement, ou null
     * @param  Closure(Model): ?Bed  $resolveBed  lit imposé par l'enregistrement, ou null
     */
    public static function checkIn(string $name, Closure $resolveStudent, Closure $resolveBed): Action
    {
        return Action::make($name)
            ->label('Installer')
            ->icon('heroicon-o-arrow-right-end-on-rectangle')
            ->color('primary')
            ->modalHeading('Installer un résident')
            ->modalSubmitActionLabel('Installer')
            ->authorize(fn (): bool => auth()->user()->can('create', Stay::class))
            ->schema(fn (?Model $record): array => [
                Select::make('student_id')
                    ->label('Résident')
                    ->visible($resolveStudent($record) === null)
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => self::searchStudentsWithoutBed($search))
                    ->getOptionLabelUsing(fn ($value): ?string => Student::find($value)?->full_name),
                Select::make('bed_id')
                    ->label('Lit')
                    ->visible($resolveBed($record) === null)
                    ->required()
                    ->searchable()
                    ->options(fn (): array => self::freeBedOptions($resolveStudent($record))),
                ...self::stayTermsFields(self::pendingRequestOf($resolveStudent($record))),
            ])
            ->action(function (array $data, ?Model $record, Action $action) use ($resolveStudent, $resolveBed): void {
                $student = $resolveStudent($record) ?? Student::findOrFail($data['student_id']);
                $bed = $resolveBed($record) ?? Bed::findOrFail($data['bed_id']);

                self::run($action, fn () => app(CheckInStudent::class)->handle($student, $bed, $data), 'Résident installé.');
            });
    }

    /**
     * @param  Closure(Model): ?Stay  $resolveStay
     */
    public static function checkOut(Closure $resolveStay): Action
    {
        return Action::make('checkOut')
            ->label('Départ')
            ->icon('heroicon-o-arrow-left-start-on-rectangle')
            ->color('warning')
            ->modalHeading('Enregistrer le départ')
            ->modalSubmitActionLabel('Valider le départ')
            ->visible(fn (Model $record): bool => $resolveStay($record)?->status === StayStatus::Active)
            ->authorize(fn (Model $record): bool => auth()->user()->can('update', $resolveStay($record)))
            ->schema(fn (Model $record): array => [
                DatePicker::make('end_date')
                    ->label('Date de départ')
                    ->default(now())
                    ->minDate($resolveStay($record)?->start_date)
                    ->required(),
                TextInput::make('deposit_returned')
                    ->label('Caution restituée')
                    ->helperText('Caution versée : '.Money::format($resolveStay($record)?->deposit))
                    ->numeric()
                    ->minValue(0)
                    ->maxValue((float) $resolveStay($record)?->deposit)
                    ->default($resolveStay($record)?->deposit)
                    ->suffix(Money::currency()),
                Toggle::make('archive_student')
                    ->label('Archiver le dossier après le départ')
                    ->helperText('Départ définitif : le résident passe dans les dossiers archivés.')
                    ->default(false),
            ])
            ->action(function (array $data, Model $record, Action $action) use ($resolveStay): void {
                $stay = $resolveStay($record);
                $endDate = Carbon::parse($data['end_date']);

                self::run($action, fn () => app(CheckOutStay::class)->handle(
                    $stay,
                    $endDate,
                    $data['deposit_returned'] !== null ? (float) $data['deposit_returned'] : null,
                ), 'Départ enregistré, le lit est libéré.');

                if ($data['archive_student'] ?? false) {
                    try {
                        app(ArchiveStudent::class)->handle($stay->student, 'Départ le '.$endDate->format('d/m/Y'));
                        Notification::make()->success()->title('Dossier archivé.')->send();
                    } catch (HousingRuleException $exception) {
                        Notification::make()->warning()->title('Dossier non archivé : '.$exception->getMessage())->send();
                    }
                }
            });
    }

    /**
     * @param  Closure(Model): ?Stay  $resolveStay
     */
    public static function transfer(Closure $resolveStay): Action
    {
        return Action::make('transfer')
            ->label('Changer de lit')
            ->icon('heroicon-o-arrows-right-left')
            ->color('gray')
            ->modalHeading('Changer de lit')
            ->modalDescription('Le séjour actuel se termine à la date choisie, un nouveau commence sur le nouveau lit au tarif de sa chambre.')
            ->visible(fn (Model $record): bool => $resolveStay($record)?->status === StayStatus::Active)
            ->authorize(fn (Model $record): bool => auth()->user()->can('update', $resolveStay($record)))
            ->schema(fn (Model $record): array => [
                Select::make('bed_id')
                    ->label('Nouveau lit')
                    ->required()
                    ->searchable()
                    ->options(fn (): array => self::freeBedOptions($resolveStay($record)?->student)),
                DatePicker::make('date')
                    ->label('Date du changement')
                    ->default(now())
                    ->minDate($resolveStay($record)?->start_date)
                    ->required(),
            ])
            ->action(function (array $data, Model $record, Action $action) use ($resolveStay): void {
                self::run($action, fn () => app(TransferStay::class)->handle(
                    $resolveStay($record),
                    Bed::findOrFail($data['bed_id']),
                    Carbon::parse($data['date']),
                ), 'Changement de lit effectué.');
            });
    }

    public static function cancelRequest(): Action
    {
        return Action::make('cancelRequest')
            ->label('Refuser')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Refuser cette demande ?')
            ->visible(fn (Stay $record): bool => $record->status === StayStatus::Pending)
            ->authorize(fn (Stay $record): bool => auth()->user()->can('update', $record))
            ->action(function (Stay $record, Action $action): void {
                self::run($action, fn () => app(CancelStayRequest::class)->handle($record), 'Demande refusée.');
            });
    }

    /**
     * Archiver un dossier (séjour et demande terminés) ; le motif est facultatif.
     *
     * @param  Closure(Model): ?Student  $resolveStudent
     */
    public static function archiveStudent(Closure $resolveStudent): Action
    {
        return Action::make('archive')
            ->label('Archiver')
            ->icon('heroicon-o-archive-box')
            ->color('gray')
            ->modalHeading(fn (Model $record): string => 'Archiver le dossier de '.$resolveStudent($record)?->full_name.' ?')
            ->modalDescription(fn (Model $record): string => self::archiveWarning($resolveStudent($record)))
            ->modalSubmitActionLabel('Archiver')
            ->visible(fn (Model $record): bool => $resolveStudent($record)?->status === StudentStatus::Active)
            ->authorize(fn (Model $record): bool => auth()->user()->can('update', $resolveStudent($record)))
            ->schema([
                Textarea::make('reason')
                    ->label('Motif')
                    ->placeholder('Fin d\'études, départ définitif, doublon…')
                    ->rows(2)
                    ->maxLength(255),
            ])
            ->action(function (array $data, Model $record, Action $action) use ($resolveStudent): void {
                self::run($action, fn () => app(ArchiveStudent::class)->handle($resolveStudent($record), $data['reason'] ?? null), 'Dossier archivé.');
            });
    }

    /**
     * @param  Closure(Model): ?Student  $resolveStudent
     */
    public static function restoreStudent(Closure $resolveStudent): Action
    {
        return Action::make('restore')
            ->label('Réactiver')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record): string => 'Réactiver le dossier de '.$resolveStudent($record)?->full_name.' ?')
            ->modalDescription('Le résident pourra de nouveau être installé et, si l\'espace résident est ouvert, se connecter.')
            ->visible(fn (Model $record): bool => $resolveStudent($record)?->status === StudentStatus::Archived)
            ->authorize(fn (Model $record): bool => auth()->user()->can('update', $resolveStudent($record)))
            ->action(function (Model $record, Action $action) use ($resolveStudent): void {
                self::run($action, fn () => app(RestoreStudent::class)->handle($resolveStudent($record)), 'Dossier réactivé.');
            });
    }

    /**
     * Archivage groupé : les dossiers qui ont encore un séjour ou une demande ouverts sont laissés de côté.
     */
    public static function archiveStudents(): BulkAction
    {
        return BulkAction::make('archiveSelected')
            ->label('Archiver la sélection')
            ->icon('heroicon-o-archive-box')
            ->color('gray')
            ->modalHeading('Archiver les dossiers sélectionnés ?')
            ->modalDescription('Les résidents encore hébergés ou avec une demande en attente ne seront pas archivés.')
            ->modalSubmitActionLabel('Archiver')
            ->authorizeIndividualRecords('update')
            ->schema([
                Textarea::make('reason')->label('Motif')->placeholder('Fin d\'année universitaire…')->rows(2)->maxLength(255),
            ])
            ->deselectRecordsAfterCompletion()
            ->action(function (array $data, EloquentCollection $records): void {
                $archived = 0;
                $skipped = 0;
                foreach ($records as $student) {
                    try {
                        app(ArchiveStudent::class)->handle($student, $data['reason'] ?? null);
                        $archived++;
                    } catch (HousingRuleException) {
                        $skipped++;
                    }
                }

                Notification::make()
                    ->title("{$archived} dossier(s) archivé(s)".($skipped > 0 ? ", {$skipped} ignoré(s) (séjour, demande en cours ou déjà archivé)" : '').'.')
                    ->status($skipped > 0 ? 'warning' : 'success')
                    ->send();
            });
    }

    private static function archiveWarning(?Student $student): string
    {
        $balance = $student ? (float) $student->balance() : 0;

        return 'Il ne pourra plus se connecter ni être installé, et son badge est retiré des pointeuses. Son historique est conservé.'
            .($balance > 0 ? ' Attention : il doit encore '.Money::format($balance).'.' : '');
    }

    /**
     * Conditions du séjour ; pré-remplies depuis la demande du résident s'il en a une.
     *
     * @return array<int, Grid|Textarea>
     */
    private static function stayTermsFields(?Stay $request): array
    {
        return [
            Grid::make(2)->schema([
                DatePicker::make('start_date')
                    ->label('Date d\'entrée')
                    ->default($request?->start_date ?? now())
                    ->required(),
                DatePicker::make('planned_end_date')
                    ->label('Départ prévu')
                    ->default($request?->planned_end_date)
                    ->after('start_date'),
                TextInput::make('deposit')
                    ->label('Caution')
                    ->numeric()
                    ->minValue(0)
                    ->maxValue(Money::MAX_DEPOSIT)
                    ->default(Setting::valueOf('default_deposit'))
                    ->suffix(Money::currency()),
                Toggle::make('with_meals')
                    ->label('Avec restauration')
                    ->helperText('Supplément mensuel : '.Money::format(Setting::valueOf('meal_monthly_fee')))
                    ->default($request?->with_meals ?? false)
                    ->inline(false),
            ]),
            Textarea::make('notes')
                ->label('Remarques')
                ->default($request?->notes)
                ->rows(2),
        ];
    }

    private static function pendingRequestOf(?Student $student): ?Stay
    {
        return $student
            ? Stay::query()->whereBelongsTo($student)->where('status', StayStatus::Pending)->first()
            : null;
    }

    /**
     * Lits libres groupés par bâtiment, limités aux bâtiments qui acceptent le résident.
     *
     * @return array<string, array<int, string>>
     */
    public static function freeBedOptions(?Student $student): array
    {
        return Bed::query()
            ->free()
            ->with('room.building')
            ->get()
            ->filter(fn (Bed $bed): bool => $bed->room->building->accepts($student?->gender))
            ->sortBy(fn (Bed $bed): string => sprintf('%s|%05d|%s|%s', $bed->room->building->name, $bed->room->floor + 100, $bed->room->number, $bed->label))
            ->groupBy(fn (Bed $bed): string => $bed->room->building->name)
            ->map(fn ($beds) => $beds->mapWithKeys(fn (Bed $bed): array => [
                $bed->id => "Ch. {$bed->room->number} · lit {$bed->label} — ".Money::format($bed->room->monthly_fee),
            ])->all())
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function searchStudentsWithoutBed(string $search): array
    {
        return Student::query()
            ->where('status', StudentStatus::Active)
            ->whereDoesntHave('activeStay')
            ->where(fn ($query) => $query
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('reg_no', 'like', "%{$search}%"))
            ->orderBy('last_name')
            ->limit(20)
            ->get()
            ->mapWithKeys(fn (Student $student): array => [$student->id => $student->full_name.($student->email ? " ({$student->email})" : '')])
            ->all();
    }

    /**
     * Exécute une transition ; une règle métier violée s'affiche en notification et garde la fenêtre ouverte.
     */
    private static function run(Action $action, Closure $operation, string $successMessage): void
    {
        try {
            $operation();
        } catch (HousingRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title($successMessage)->send();
    }
}
