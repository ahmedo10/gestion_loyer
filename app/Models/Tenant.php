<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Enums\TenantKind;
use App\Enums\TenantStatus;
use App\Support\Money;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Locataire : particulier, ou société représentée par une personne de contact (last_name / first_name).
 */
#[Fillable([
    'kind', 'first_name', 'last_name', 'company_name', 'tax_id', 'birth_date', 'nationality', 'national_id', 'national_id_issued_on',
    'national_id_issued_place', 'occupation', 'phone', 'phone_alt', 'email', 'address', 'city',
    'guarantor_name', 'guarantor_phone', 'guarantor_national_id', 'guarantor_address', 'notes', 'status', 'archived_at', 'archived_by',
    'archive_reason', 'discount_type', 'discount_value', 'discount_reason',
])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => TenantKind::class,
            'status' => TenantStatus::class,
            'birth_date' => 'date',
            'national_id_issued_on' => 'date',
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
     * @param  Builder<Tenant>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', TenantStatus::Active);
    }

    /**
     * @param  Builder<Tenant>  $query
     */
    public function scopeArchived(Builder $query): void
    {
        $query->where('status', TenantStatus::Archived);
    }

    /**
     * Recherche par nom, société, téléphone, email ou pièce d'identité.
     *
     * @param  Builder<Tenant>  $query
     */
    public function scopeSearch(Builder $query, string $search): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('first_name', 'like', "%{$search}%")
            ->orWhere('last_name', 'like', "%{$search}%")
            ->orWhere('company_name', 'like', "%{$search}%")
            ->orWhere('phone', 'like', "%{$search}%")
            ->orWhere('email', 'like', "%{$search}%")
            ->orWhere('national_id', 'like', "%{$search}%"));
    }

    /**
     * Nom de la personne (ou du représentant d'une société).
     *
     * @return Attribute<string, never>
     */
    protected function personName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.$this->last_name));
    }

    /**
     * Nom affiché : raison sociale d'une société, sinon prénom et nom.
     *
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => $this->kind === TenantKind::Company && filled($this->company_name)
            ? $this->company_name
            : $this->person_name);
    }

    /**
     * « Société X (rep. Ali Ben Salah) » ou le nom ; suivi du téléphone pour les listes de choix.
     */
    public function optionLabel(): string
    {
        return $this->full_name
            .($this->kind === TenantKind::Company && filled($this->company_name) ? ' (rep. '.$this->person_name.')' : '')
            .($this->phone ? ' · '.$this->phone : '');
    }

    /**
     * @return HasMany<Lease, $this>
     */
    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    /**
     * Locations réservées ou en cours.
     *
     * @return HasMany<Lease, $this>
     */
    public function openLeases(): HasMany
    {
        return $this->hasMany(Lease::class)->whereIn('status', LeaseStatus::occupying());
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
     * @param  Builder<Tenant>  $query
     */
    public function scopeWithBalance(Builder $query): void
    {
        $query
            ->withSum(['invoices as invoiced_total' => fn (Builder $q) => $q->where('status', '!=', InvoiceStatus::Cancelled)], 'amount')
            ->withSum(['payments as paid_total' => fn (Builder $q) => $q->whereNull('cancelled_at')], 'amount');
    }

    /**
     * Locataires ayant au moins une facture en retard, avec overdue_total, overdue_count et oldest_due_date.
     *
     * @param  Builder<Tenant>  $query
     */
    public function scopeWithUnpaidSummary(Builder $query): void
    {
        $overdue = fn (): Builder => Invoice::query()->overdue()->whereColumn('invoices.tenant_id', 'tenants.id');

        $query
            ->whereHas('invoices', fn (Builder $q) => $q->overdue())
            ->select('tenants.*')
            ->selectSub($overdue()->selectRaw('SUM(amount - paid_amount)'), 'overdue_total')
            ->selectSub($overdue()->selectRaw('COUNT(*)'), 'overdue_count')
            ->selectSub($overdue()->selectRaw('MIN(due_date)'), 'oldest_due_date');
    }

    /**
     * Solde dû par le locataire (négatif = avance), en chaîne décimale.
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
     * Remise permanente en clair : « 10 % sur le loyer (client fidèle) ».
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
     * Cumuls financiers des factures non annulées : brut (loyers, frais, charges) − remises = net facturé,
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
}
