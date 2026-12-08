<?php

namespace App\Filament\Actions;

use App\Actions\Billing\AddInvoiceLine;
use App\Actions\Billing\CancelInvoice;
use App\Actions\Billing\CancelPayment;
use App\Actions\Billing\CreateExtraInvoice;
use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Actions\Billing\RecordPayment;
use App\Actions\Billing\RemoveInvoiceLine;
use App\Actions\Billing\SetStudentDiscount;
use App\Enums\DiscountType;
use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\StudentStatus;
use App\Exceptions\BillingRuleException;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Payment;
use App\Models\Student;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Actions Filament de facturation ; chacune délègue à la classe métier correspondante (App\Actions\Billing).
 */
class BillingActions
{
    /**
     * Encaisser un paiement ; le résident est imposé par l'enregistrement ou choisi dans la fenêtre.
     *
     * @param  Closure(?Model): ?Student  $resolveStudent
     */
    public static function recordPayment(Closure $resolveStudent): Action
    {
        return Action::make('recordPayment')
            ->label('Encaisser')
            ->icon('heroicon-o-banknotes')
            ->color('success')
            ->modalHeading('Encaisser un paiement')
            ->modalSubmitActionLabel('Encaisser et voir le reçu')
            ->authorize(fn (): bool => auth()->user()->can('create', Payment::class))
            ->schema(fn (?Model $record): array => [
                Select::make('student_id')
                    ->label('Résident')
                    ->visible($resolveStudent($record) === null)
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => self::searchStudents($search))
                    ->getOptionLabelUsing(fn ($value): ?string => Student::find($value)?->full_name)
                    ->live()
                    ->helperText(fn ($state): ?string => $state ? self::balanceHint(Student::find($state)) : null),
                Grid::make(2)->schema([
                    TextInput::make('amount')
                        ->label('Montant')
                        ->numeric()
                        ->minValue(0.001)
                        ->maxValue(Money::MAX_PAYMENT)
                        ->suffix(Money::currency())
                        ->default(fn (): ?string => ($student = $resolveStudent($record)) && (float) $student->balance() > 0 ? $student->balance() : null)
                        ->helperText(fn (): ?string => ($student = $resolveStudent($record)) ? self::balanceHint($student) : null)
                        ->required(),
                    Select::make('method')
                        ->label('Mode de paiement')
                        ->options(PaymentMethod::class)
                        ->default(PaymentMethod::Cash)
                        ->required(),
                    DateTimePicker::make('paid_at')
                        ->label('Date')
                        ->default(now())
                        ->maxDate(now())
                        ->seconds(false)
                        ->required(),
                    TextInput::make('reference')
                        ->label('Référence')
                        ->placeholder('N° de chèque, de virement…')
                        ->maxLength(100),
                ]),
                Textarea::make('notes')->label('Remarques')->rows(2)->maxLength(255),
            ])
            ->action(function (array $data, ?Model $record, Action $action) use ($resolveStudent): void {
                $student = $resolveStudent($record) ?? Student::findOrFail($data['student_id']);

                try {
                    $payment = app(RecordPayment::class)->handle(
                        $student,
                        $data['amount'],
                        $data['method'] instanceof PaymentMethod ? $data['method'] : PaymentMethod::from($data['method']),
                        Carbon::parse($data['paid_at']),
                        $data['reference'] ?? null,
                        $data['notes'] ?? null,
                    );
                } catch (BillingRuleException $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();
                    $action->halt();
                }

                Notification::make()
                    ->success()
                    ->title("Paiement encaissé : reçu {$payment->receipt_number}")
                    ->actions([
                        Action::make('receipt')->label('Imprimer le reçu')->url(route('receipts.show', $payment), shouldOpenInNewTab: true),
                    ])
                    ->persistent()
                    ->send();
            });
    }

    public static function cancelPayment(): Action
    {
        return Action::make('cancelPayment')
            ->label('Annuler')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading('Annuler ce paiement')
            ->modalDescription('Le reçu reste consultable, marqué « annulé ». Les factures qu\'il réglait redeviennent dues.')
            ->modalSubmitActionLabel('Annuler le paiement')
            ->visible(fn (Payment $record): bool => ! $record->isCancelled())
            ->authorize(fn (Payment $record): bool => auth()->user()->can('update', $record))
            ->schema([
                TextInput::make('reason')->label('Motif')->placeholder('Chèque rejeté, erreur de saisie…')->required()->maxLength(255),
            ])
            ->action(function (array $data, Payment $record, Action $action): void {
                self::run($action, fn () => app(CancelPayment::class)->handle($record, $data['reason']), 'Paiement annulé.');
            });
    }

    public static function cancelInvoice(): Action
    {
        return Action::make('cancelInvoice')
            ->label('Annuler')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading('Annuler cette facture ?')
            ->modalDescription('Les sommes déjà versées seront reportées sur les autres factures de le résident.')
            ->visible(fn (Invoice $record): bool => $record->status !== InvoiceStatus::Cancelled)
            ->authorize(fn (Invoice $record): bool => auth()->user()->can('update', $record))
            ->action(function (Invoice $record, Action $action): void {
                self::run($action, fn () => app(CancelInvoice::class)->handle($record), 'Facture annulée.');
            });
    }

    /**
     * Facture spécifique (frais, dégâts…) ; le résident est imposé par l'enregistrement ou choisi dans la fenêtre.
     *
     * @param  Closure(?Model): ?Student  $resolveStudent
     */
    public static function createExtraInvoice(Closure $resolveStudent): Action
    {
        return Action::make('createExtraInvoice')
            ->label('Nouvelle facture')
            ->icon('heroicon-o-document-plus')
            ->color('gray')
            ->modalHeading('Facture spécifique')
            ->modalDescription('Hors loyer mensuel : frais de dossier, dégâts, nuits supplémentaires, blanchisserie… Elle se règle comme les loyers.')
            ->modalSubmitActionLabel('Créer la facture')
            ->modalWidth('3xl')
            ->authorize(fn (): bool => auth()->user()->can('create', Invoice::class))
            ->schema(fn (?Model $record): array => [
                Select::make('student_id')
                    ->label('Résident')
                    ->visible($resolveStudent($record) === null)
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => self::searchStudents($search))
                    ->getOptionLabelUsing(fn ($value): ?string => Student::find($value)?->full_name),
                Grid::make(3)->schema([
                    TextInput::make('label')->label('Intitulé')->placeholder('Frais de dossier')->required()->maxLength(150)->columnSpan(2),
                    Select::make('period')->label('Mois')->options(self::monthOptions())->default(now()->format('Y-m'))->required(),
                ]),
                Repeater::make('lines')
                    ->label('Lignes')
                    ->schema([
                        Select::make('type')
                            ->label('Type')
                            ->options([InvoiceLineType::Fee->value => 'Frais', InvoiceLineType::Discount->value => 'Remise'])
                            ->default(InvoiceLineType::Fee->value)
                            ->required(),
                        TextInput::make('label')->label('Libellé')->required()->maxLength(150),
                        TextInput::make('amount')->label('Montant')->numeric()->minValue(0.001)->maxValue(Money::MAX_INVOICE_LINE)->suffix(Money::currency())->required(),
                    ])
                    ->columns(3)
                    ->minItems(1)
                    ->defaultItems(1)
                    ->addActionLabel('Ajouter une ligne'),
                Grid::make(2)->schema([
                    DatePicker::make('due_date')->label('Échéance')->default(now()->addDays(7))->required(),
                    Textarea::make('notes')->label('Remarques')->rows(1)->maxLength(500),
                ]),
            ])
            ->action(function (array $data, ?Model $record, Action $action) use ($resolveStudent): void {
                $student = $resolveStudent($record) ?? Student::findOrFail($data['student_id']);

                self::run($action, fn () => app(CreateExtraInvoice::class)->handle(
                    $student,
                    $data['label'],
                    Carbon::createFromFormat('Y-m-d', $data['period'].'-01'),
                    Carbon::parse($data['due_date']),
                    array_values($data['lines']),
                    $data['notes'] ?? null,
                ), 'Facture créée pour '.$student->full_name.'.');
            });
    }

    /**
     * Ajouter un frais ou une remise à une facture existante.
     */
    public static function addInvoiceLine(): Action
    {
        return Action::make('addInvoiceLine')
            ->label('Remise ou frais')
            ->icon('heroicon-o-plus-circle')
            ->color('gray')
            ->modalHeading(fn (Invoice $record): string => 'Ajuster la facture '.$record->title.' — '.$record->student->full_name)
            ->modalDescription(fn (Invoice $record): string => 'Montant actuel : '.Money::format($record->amount).'. Le règlement de le résident est recalculé automatiquement.')
            ->modalSubmitActionLabel('Ajouter')
            ->visible(fn (Invoice $record): bool => $record->status !== InvoiceStatus::Cancelled)
            ->authorize(fn (Invoice $record): bool => auth()->user()->can('update', $record))
            ->schema([
                ToggleButtons::make('type')
                    ->label('Type')
                    ->options([InvoiceLineType::Discount->value => 'Remise', InvoiceLineType::Fee->value => 'Frais'])
                    ->colors([InvoiceLineType::Discount->value => 'success', InvoiceLineType::Fee->value => 'warning'])
                    ->icons([InvoiceLineType::Discount->value => 'heroicon-o-minus-circle', InvoiceLineType::Fee->value => 'heroicon-o-plus-circle'])
                    ->default(InvoiceLineType::Discount->value)
                    ->inline()
                    ->live()
                    ->required(),
                ToggleButtons::make('unit')
                    ->label('Remise en')
                    ->options([DiscountType::Amount->value => 'Montant', DiscountType::Percent->value => 'Pourcentage de la facture'])
                    ->default(DiscountType::Amount->value)
                    ->inline()
                    ->live()
                    ->visible(fn (Get $get): bool => $get('type') === InvoiceLineType::Discount->value),
                Grid::make(2)->schema([
                    TextInput::make('label')->label('Libellé')->placeholder('Remise fidélité, frais de clé perdue…')->required()->maxLength(150),
                    TextInput::make('amount')
                        ->label(fn (Get $get): string => self::isPercentDiscount($get) ? 'Pourcentage' : 'Montant')
                        ->numeric()
                        ->minValue(0.001)
                        ->maxValue(fn (Get $get): int => self::isPercentDiscount($get) ? 100 : Money::MAX_INVOICE_LINE)
                        ->suffix(fn (Get $get): string => self::isPercentDiscount($get) ? '%' : Money::currency())
                        ->required(),
                ]),
            ])
            ->action(function (array $data, Invoice $record, Action $action): void {
                $type = InvoiceLineType::from($data['type']);
                $amount = $data['amount'];
                $label = $data['label'];

                if ($type === InvoiceLineType::Discount && ($data['unit'] ?? null) === DiscountType::Percent->value) {
                    $amount = Money::fromMillimes(DiscountType::Percent->millimesOf(Money::toMillimes($record->amount), $data['amount']));
                    $label .= ' ('.DiscountType::Percent->describe($data['amount']).')';
                }

                self::run($action, fn () => app(AddInvoiceLine::class)->handle($record, $type, $label, $amount), 'Facture ajustée.');
            });
    }

    /**
     * Remise permanente du résident, appliquée au loyer de chaque facture mensuelle générée ensuite.
     *
     * @param  Closure(Model): Student  $resolveStudent
     */
    public static function setStandingDiscount(Closure $resolveStudent): Action
    {
        return Action::make('setStandingDiscount')
            ->label('Remise')
            ->icon('heroicon-o-receipt-percent')
            ->color('gray')
            ->modalHeading(fn (Model $record): string => 'Remise permanente — '.$resolveStudent($record)->full_name)
            ->modalDescription('Appliquée au loyer de chaque facture mensuelle générée à partir de maintenant (pas aux options ni aux factures déjà émises). Pour une facture déjà émise, utilisez « Remise ou frais » sur la facture.')
            ->modalSubmitActionLabel('Enregistrer')
            ->authorize(fn (): bool => auth()->user()->hasRole(Role::Manager, Role::Accountant))
            ->fillForm(fn (Model $record): array => [
                'type' => $resolveStudent($record)->discount_type?->value ?? DiscountType::Percent->value,
                'value' => $resolveStudent($record)->discount_value,
                'reason' => $resolveStudent($record)->discount_reason,
            ])
            ->schema([
                ToggleButtons::make('type')
                    ->label('Type de remise')
                    ->options([DiscountType::Percent->value => 'Pourcentage du loyer', DiscountType::Amount->value => 'Montant fixe par mois', 'none' => 'Aucune remise'])
                    ->colors(['none' => 'gray'])
                    ->inline()
                    ->live()
                    ->required(),
                Grid::make(2)
                    ->visible(fn (Get $get): bool => $get('type') !== 'none')
                    ->schema([
                        TextInput::make('value')
                            ->label(fn (Get $get): string => $get('type') === DiscountType::Percent->value ? 'Pourcentage' : 'Montant')
                            ->numeric()
                            ->minValue(0.001)
                            ->maxValue(fn (Get $get): int => $get('type') === DiscountType::Percent->value ? 100 : Money::MAX_MONTHLY_FEE)
                            ->suffix(fn (Get $get): string => $get('type') === DiscountType::Percent->value ? '%' : Money::currency())
                            ->required(fn (Get $get): bool => $get('type') !== 'none'),
                        TextInput::make('reason')->label('Motif')->placeholder('Boursière, fratrie, convention…')->maxLength(150),
                    ]),
            ])
            ->action(function (array $data, Model $record, Action $action) use ($resolveStudent): void {
                $type = $data['type'] === 'none' ? null : DiscountType::from($data['type']);

                self::run(
                    $action,
                    fn () => app(SetStudentDiscount::class)->handle($resolveStudent($record), $type, $data['value'] ?? null, $data['reason'] ?? null),
                    $type === null ? 'Remise retirée.' : 'Remise enregistrée.',
                );
            });
    }

    private static function isPercentDiscount(Get $get): bool
    {
        return $get('type') === InvoiceLineType::Discount->value && $get('unit') === DiscountType::Percent->value;
    }

    public static function removeInvoiceLine(): Action
    {
        return Action::make('removeInvoiceLine')
            ->label('Retirer')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (InvoiceLine $record): string => 'Retirer « '.$record->label.' » ?')
            ->modalDescription('Le montant de la facture et le règlement de le résident sont recalculés.')
            ->visible(fn (InvoiceLine $record): bool => $record->type !== InvoiceLineType::Rent && $record->invoice->status !== InvoiceStatus::Cancelled)
            ->authorize(fn (InvoiceLine $record): bool => auth()->user()->can('update', $record->invoice))
            ->action(function (InvoiceLine $record, Action $action): void {
                self::run($action, fn () => app(RemoveInvoiceLine::class)->handle($record), 'Ligne retirée.');
            });
    }

    public static function generateInvoices(): Action
    {
        return Action::make('generateInvoices')
            ->label('Générer les factures')
            ->icon('heroicon-o-document-plus')
            ->modalHeading('Générer les factures du mois')
            ->modalDescription('Crée une facture par séjour ayant occupé un lit pendant le mois. Les factures déjà émises ne sont pas modifiées.')
            ->modalSubmitActionLabel('Générer')
            ->authorize(fn (): bool => auth()->user()->can('create', Invoice::class))
            ->schema([
                Select::make('month')
                    ->label('Mois')
                    ->options(self::monthOptions())
                    ->default(now()->format('Y-m'))
                    ->required(),
            ])
            ->action(function (array $data): void {
                $count = app(GenerateMonthlyInvoices::class)->handle(Carbon::createFromFormat('Y-m-d', $data['month'].'-01'));

                Notification::make()
                    ->success()
                    ->title($count > 0 ? "{$count} facture(s) créée(s)." : 'Aucune nouvelle facture : ce mois est déjà facturé.')
                    ->send();
            });
    }

    /**
     * Trois mois passés, le mois courant et le suivant.
     *
     * @return array<string, string>
     */
    private static function monthOptions(): array
    {
        return collect(range(-3, 1))
            ->mapWithKeys(fn (int $offset): array => [
                ($month = now()->startOfMonth()->addMonths($offset))->format('Y-m') => ucfirst($month->locale('fr')->translatedFormat('F Y')),
            ])
            ->all();
    }

    private static function balanceHint(?Student $student): ?string
    {
        if ($student === null) {
            return null;
        }
        $balance = (float) $student->balance();

        return match (true) {
            $balance > 0 => 'Reste dû : '.Money::format($balance),
            $balance < 0 => 'Avance : '.Money::format(-$balance),
            default => 'Aucun impayé.',
        };
    }

    /**
     * @return array<int, string>
     */
    private static function searchStudents(string $search): array
    {
        return Student::query()
            ->where('status', StudentStatus::Active)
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

    private static function run(Action $action, Closure $operation, string $successMessage): void
    {
        try {
            $operation();
        } catch (BillingRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title($successMessage)->send();
    }
}
