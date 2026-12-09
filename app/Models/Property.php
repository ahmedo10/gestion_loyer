<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\RentalMode;
use App\Support\Money;
use Database\Factories\PropertyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Bien proposé à la location : logement, local professionnel, terrain, véhicule ou matériel.
 * Son statut est fixé par le gérant ; son occupation se déduit des locations réservées ou en cours.
 */
#[Fillable([
    'building_id', 'reference', 'name', 'type', 'address', 'city', 'floor', 'area', 'rooms_count', 'furnished',
    'identifier', 'rental_mode', 'monthly_rent', 'daily_rate', 'deposit', 'status', 'description', 'photo_path', 'notes',
])]
class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PropertyType::class,
            'rental_mode' => RentalMode::class,
            'status' => PropertyStatus::class,
            'floor' => 'integer',
            'area' => 'decimal:2',
            'rooms_count' => 'integer',
            'furnished' => 'boolean',
            'monthly_rent' => 'decimal:3',
            'daily_rate' => 'decimal:3',
            'deposit' => 'decimal:3',
        ];
    }

    /**
     * Référence libre suivante pour un type : « APP-0003 ».
     */
    public static function nextReference(PropertyType $type): string
    {
        $prefix = $type->referencePrefix().'-';
        $last = self::query()->where('reference', 'like', $prefix.'%')->pluck('reference')
            ->map(fn (string $reference): int => (int) substr($reference, strlen($prefix)))
            ->max() ?? 0;

        return sprintf('%s%04d', $prefix, $last + 1);
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<Lease, $this>
     */
    public function leases(): HasMany
    {
        return $this->hasMany(Lease::class);
    }

    /**
     * Location en cours (clés remises) : il y en a au plus une.
     *
     * @return HasOne<Lease, $this>
     */
    public function activeLease(): HasOne
    {
        return $this->hasOne(Lease::class)->where('status', LeaseStatus::Active);
    }

    /**
     * Prochaine réservation à venir.
     *
     * @return HasOne<Lease, $this>
     */
    public function nextReservation(): HasOne
    {
        return $this->hasOne(Lease::class)->where('status', LeaseStatus::Reserved)->orderBy('start_date');
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Rentabilité du bien sur une année (ou depuis le début avec null) : loyers et frais facturés (factures non annulées,
     * par mois facturé), sommes encaissées sur ces factures, dépenses validées et en attente (par date de dépense),
     * résultat net = encaissé − dépenses validées. Montants en chaînes décimales.
     *
     * @return array{invoiced: string, collected: string, expenses: string, pending_expenses: string, net: string}
     */
    public function profitability(?int $year = null): array
    {
        // Mémorisé le temps de la requête : la fiche affiche plusieurs indicateurs de la même période
        return once(function () use ($year): array {
            return $this->computeProfitability($year);
        });
    }

    /**
     * @return array{invoiced: string, collected: string, expenses: string, pending_expenses: string, net: string}
     */
    private function computeProfitability(?int $year): array
    {
        $invoices = Invoice::query()
            ->whereIn('lease_id', $this->leases()->select('id'))
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->when($year, fn (Builder $query) => $query->where('period', 'like', $year.'-%'));
        $expenses = fn (): HasMany => $this->expenses()->when($year, fn (Builder $query) => $query->whereYear('spent_on', $year));

        $collected = Money::toMillimes((clone $invoices)->sum('paid_amount'));
        $approved = Money::toMillimes($expenses()->approved()->sum('amount'));

        return [
            'invoiced' => Money::fromMillimes(Money::toMillimes($invoices->sum('amount'))),
            'collected' => Money::fromMillimes($collected),
            'expenses' => Money::fromMillimes($approved),
            'pending_expenses' => Money::fromMillimes(Money::toMillimes($expenses()->pending()->sum('amount'))),
            'net' => Money::fromMillimes($collected - $approved),
        ];
    }

    /**
     * @return HasMany<MaintenanceRequest, $this>
     */
    public function maintenanceRequests(): HasMany
    {
        return $this->hasMany(MaintenanceRequest::class);
    }

    /**
     * @param  Builder<Property>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('status', PropertyStatus::Available);
    }

    /**
     * Biens libres sur toute la période [from, until[ (until null = sans fin prévue).
     *
     * @param  Builder<Property>  $query
     */
    public function scopeFreeBetween(Builder $query, Carbon $from, ?Carbon $until, ?int $ignoreLeaseId = null): void
    {
        $query->whereDoesntHave('leases', fn (Builder $leases) => $leases
            ->overlapping($from, $until)
            ->when($ignoreLeaseId, fn (Builder $q) => $q->whereKeyNot($ignoreLeaseId)));
    }

    /**
     * Biens qui acceptent une formule (longue ou courte durée).
     *
     * @param  Builder<Property>  $query
     */
    public function scopeOffering(Builder $query, LeaseKind $kind): void
    {
        $query->whereIn('rental_mode', $kind === LeaseKind::LongTerm
            ? [RentalMode::LongTerm, RentalMode::Both]
            : [RentalMode::ShortTerm, RentalMode::Both]);
    }

    /**
     * « APP-0003 · Appartement S+2 Lafayette ».
     */
    public function displayName(): string
    {
        return $this->reference.' · '.$this->name;
    }

    /**
     * Tarif de référence pour une formule : loyer mensuel ou tarif journalier.
     */
    public function rateFor(LeaseKind $kind): string
    {
        return $kind === LeaseKind::LongTerm ? (string) $this->monthly_rent : (string) $this->daily_rate;
    }

    public function floorLabel(): ?string
    {
        return match (true) {
            $this->floor === null => null,
            $this->floor === 0 => 'Rez-de-chaussée',
            $this->floor < 0 => 'Sous-sol '.abs($this->floor),
            default => 'Étage '.$this->floor,
        };
    }

    /**
     * « Lafayette, Tunis » ; à défaut l'adresse de l'immeuble.
     */
    public function fullAddress(): ?string
    {
        $address = trim(($this->address ?: $this->building?->address).', '.($this->city ?: $this->building?->city), ', ');

        return $address !== '' ? $address : null;
    }
}
