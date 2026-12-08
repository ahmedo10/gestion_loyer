<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\Gender;
use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\StayStatus;
use App\Enums\StudentStatus;
use App\Enums\UnpaidLevel;
use App\Support\Money;
use Database\Factories\StudentFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasName;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Résident hébergé (ou candidat) ; se connecte à l'espace résident.
 */
#[Fillable([
    'reg_no', 'first_name', 'last_name', 'gender', 'birth_date', 'national_id', 'national_id_issued_on',
    'national_id_issued_place', 'occupation', 'phone', 'email', 'password', 'space_access',
    'university', 'field_of_study', 'study_year', 'guardian_name', 'guardian_relation', 'guardian_phone',
    'emergency_phone', 'address', 'city', 'photo_path', 'status', 'archived_at', 'archived_by', 'archive_reason',
    'password_changed_at', 'discount_type', 'discount_value', 'discount_reason',
])]
#[Hidden(['password', 'remember_token'])]
class Student extends Authenticatable implements FilamentUser, HasName
{
    /** @use HasFactory<StudentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'status' => StudentStatus::class,
            'birth_date' => 'date',
            'national_id_issued_on' => 'date',
            'password' => 'hashed',
            'space_access' => 'boolean',
            'password_changed_at' => 'datetime',
            'archived_at' => 'datetime',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /**
     * @param  Builder<Student>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', StudentStatus::Active);
    }

    /**
     * @param  Builder<Student>  $query
     */
    public function scopeArchived(Builder $query): void
    {
        $query->where('status', StudentStatus::Archived);
    }

    /**
     * Espace résident ouvert par le gérant (Paramètres) ; fermé par défaut tant que le foyer
     * n'utilise l'application que pour sa gestion administrative.
     */
    public static function spaceIsOpen(): bool
    {
        return Setting::valueOf('student_space_enabled') === '1';
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'student'
            && self::spaceIsOpen()
            && $this->status === StudentStatus::Active
            && $this->space_access
            && $this->password !== null;
    }

    public function getFilamentName(): string
    {
        return $this->full_name;
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /**
     * @return HasMany<Stay, $this>
     */
    public function stays(): HasMany
    {
        return $this->hasMany(Stay::class);
    }

    /**
     * Séjour ouvert (demande en attente ou occupation en cours) : il y en a au plus un.
     *
     * @return HasOne<Stay, $this>
     */
    public function openStay(): HasOne
    {
        return $this->hasOne(Stay::class, 'open_student_id');
    }

    /**
     * @return HasOne<Stay, $this>
     */
    public function activeStay(): HasOne
    {
        return $this->hasOne(Stay::class)->where('status', StayStatus::Active);
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    /**
     * Ajoute invoiced_total et paid_total ; solde = facturé - payé (négatif = avance).
     *
     * @param  Builder<Student>  $query
     */
    public function scopeWithBalance(Builder $query): void
    {
        $query
            ->withSum(['invoices as invoiced_total' => fn (Builder $q) => $q->where('status', '!=', InvoiceStatus::Cancelled)], 'amount')
            ->withSum(['payments as paid_total' => fn (Builder $q) => $q->whereNull('cancelled_at')], 'amount');
    }

    /**
     * Résidents ayant au moins un loyer en retard, avec overdue_total, overdue_count, oldest_due_date et to_block_count.
     *
     * @param  Builder<Student>  $query
     */
    public function scopeWithUnpaidSummary(Builder $query): void
    {
        $overdue = fn (): Builder => Invoice::query()->overdue()->whereColumn('invoices.student_id', 'students.id');

        $query
            ->whereHas('invoices', fn (Builder $q) => $q->overdue())
            ->select('students.*')
            ->selectSub($overdue()->selectRaw('SUM(amount - paid_amount)'), 'overdue_total')
            ->selectSub($overdue()->selectRaw('COUNT(*)'), 'overdue_count')
            ->selectSub($overdue()->selectRaw('MIN(due_date)'), 'oldest_due_date')
            ->selectSub(Invoice::query()->toBlock()->whereColumn('invoices.student_id', 'students.id')->selectRaw('COUNT(*)'), 'to_block_count');
    }

    /**
     * Ajoute has_active_stay et has_blocking_debt, lus par ResolveAccessStatus sans requête supplémentaire.
     *
     * @param  Builder<Student>  $query
     */
    public function scopeWithAccessFacts(Builder $query): void
    {
        $query->withExists([
            'stays as has_active_stay' => fn (Builder $q) => $q->where('status', StayStatus::Active),
            'invoices as has_blocking_debt' => fn (Builder $q) => $q->toBlock(),
        ]);
    }

    /**
     * Niveau d'alerte, à partir de to_block_count chargé par withUnpaidSummary().
     */
    public function unpaidLevel(): ?UnpaidLevel
    {
        $attributes = $this->getAttributes();
        if (! array_key_exists('to_block_count', $attributes)) {
            return null;
        }

        return (int) $attributes['to_block_count'] > 0 ? UnpaidLevel::Block : UnpaidLevel::Late;
    }

    /**
     * Solde dû par le résident (négatif = avance), en chaîne décimale.
     */
    public function balance(): string
    {
        $loaded = $this->getAttributes();
        $invoiced = array_key_exists('invoiced_total', $loaded)
            ? $loaded['invoiced_total']
            : $this->invoices()->where('status', '!=', InvoiceStatus::Cancelled)->sum('amount');
        $paid = array_key_exists('paid_total', $loaded)
            ? $loaded['paid_total']
            : $this->payments()->whereNull('cancelled_at')->sum('amount');

        return Money::fromMillimes(Money::toMillimes($invoiced) - Money::toMillimes($paid));
    }

    public function hasStandingDiscount(): bool
    {
        return $this->discount_type !== null && (float) $this->discount_value > 0;
    }

    /**
     * Remise permanente en clair : « 10 % sur le loyer (boursière) ».
     */
    public function standingDiscountLabel(): ?string
    {
        if (! $this->hasStandingDiscount()) {
            return null;
        }

        return $this->discount_type->describe($this->discount_value).' sur le loyer'
            .($this->discount_reason ? ' ('.$this->discount_reason.')' : '');
    }

    /**
     * Cumuls financiers des factures non annulées : brut (loyers, frais, options) − remises = net facturé,
     * net facturé − payé = solde (identique à balance()).
     *
     * @return array{gross: string, discounts: string, invoiced: string, paid: string, balance: string, invoices: int}
     */
    public function financeSummary(): array
    {
        // Mémorisé le temps de la requête : la fiche affiche plusieurs cumuls
        return once(function (): array {
            $invoices = $this->invoices()->with('lines')->where('status', '!=', InvoiceStatus::Cancelled)->get();
            $gross = 0;
            $discounts = 0;
            $invoiced = 0;

            foreach ($invoices as $invoice) {
                $invoiced += Money::toMillimes($invoice->amount);

                if ($invoice->lines->isEmpty()) {
                    // Facture antérieure aux lignes : son montant est entièrement du loyer
                    $gross += Money::toMillimes($invoice->amount);

                    continue;
                }

                foreach ($invoice->lines as $line) {
                    $millimes = Money::toMillimes($line->amount);
                    $line->type === InvoiceLineType::Discount ? $discounts -= $millimes : $gross += $millimes;
                }
            }

            $paid = Money::toMillimes($this->payments()->whereNull('cancelled_at')->sum('amount'));

            return [
                'gross' => Money::fromMillimes($gross),
                'discounts' => Money::fromMillimes($discounts),
                'invoiced' => Money::fromMillimes($invoiced),
                'paid' => Money::fromMillimes($paid),
                'balance' => Money::fromMillimes($invoiced - $paid),
                'invoices' => $invoices->count(),
            ];
        });
    }

    /**
     * @return MorphOne<AccessIdentity, $this>
     */
    public function accessIdentity(): MorphOne
    {
        return $this->morphOne(AccessIdentity::class, 'holder');
    }

    /**
     * @return MorphMany<AccessLog, $this>
     */
    public function accessLogs(): MorphMany
    {
        return $this->morphMany(AccessLog::class, 'holder');
    }
}
