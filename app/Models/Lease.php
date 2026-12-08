<?php

namespace App\Models;

use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use Database\Factories\LeaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Location d'un bien par un locataire : réservée, en cours (clés remises), terminée ou annulée.
 * Longue durée : rent_amount est le loyer mensuel ; courte durée : c'est le tarif journalier.
 * Les transitions passent par App\Actions\Leasing\* pour garantir les règles métier.
 */
#[Fillable([
    'tenant_id', 'property_id', 'kind', 'status', 'start_date', 'planned_end_date', 'end_date',
    'rent_amount', 'deposit', 'deposit_returned', 'notes', 'created_by',
])]
class Lease extends Model
{
    /** @use HasFactory<LeaseFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => LeaseKind::class,
            'status' => LeaseStatus::class,
            'start_date' => 'date',
            'planned_end_date' => 'date',
            'end_date' => 'date',
            'rent_amount' => 'decimal:3',
            'deposit' => 'decimal:3',
            'deposit_returned' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<LeaseCharge, $this>
     */
    public function charges(): HasMany
    {
        return $this->hasMany(LeaseCharge::class);
    }

    /**
     * @return HasMany<Contract, $this>
     */
    public function contracts(): HasMany
    {
        return $this->hasMany(Contract::class);
    }

    /**
     * Dernier contrat établi (brouillon, en vigueur ou clos).
     *
     * @return HasOne<Contract, $this>
     */
    public function latestContract(): HasOne
    {
        return $this->hasOne(Contract::class)->latestOfMany();
    }

    /**
     * Charges et services actifs facturés avec le loyer.
     *
     * @return HasMany<LeaseCharge, $this>
     */
    public function activeCharges(): HasMany
    {
        return $this->hasMany(LeaseCharge::class)->where('status', 'active');
    }

    /**
     * « LOC-00012 ».
     *
     * @return Attribute<string, never>
     */
    protected function reference(): Attribute
    {
        return Attribute::get(fn (): string => sprintf('LOC-%05d', $this->id));
    }

    /**
     * Fin de la période occupée : sortie effective, sinon fin prévue (null = sans fin prévue).
     */
    public function occupiedUntil(): ?Carbon
    {
        return $this->end_date ?? $this->planned_end_date;
    }

    /**
     * Nombre de jours facturés d'une courte durée : la date de fin n'est pas comptée, minimum un jour.
     */
    public function billableDays(): int
    {
        $until = $this->occupiedUntil();

        return $until ? max(1, (int) $this->start_date->diffInDays($until)) : 1;
    }

    /**
     * @param  Builder<Lease>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', LeaseStatus::Active);
    }

    /**
     * @param  Builder<Lease>  $query
     */
    public function scopeReserved(Builder $query): void
    {
        $query->where('status', LeaseStatus::Reserved);
    }

    /**
     * Locations réservées ou en cours dont la période croise [from, until[ (until null = sans fin).
     * La date de fin est exclue : un bien rendu le 10 peut être reloué le 10.
     * Une location en cours dont la fin prévue est dépassée occupe le bien au moins jusqu'à aujourd'hui,
     * tant que son retour n'est pas enregistré.
     *
     * @param  Builder<Lease>  $query
     */
    public function scopeOverlapping(Builder $query, Carbon $from, ?Carbon $until): void
    {
        $query
            ->whereIn('status', LeaseStatus::occupying())
            ->when($until, fn (Builder $q) => $q->where('start_date', '<', $until->toDateString()))
            ->where(fn (Builder $q) => $q
                ->whereNull('planned_end_date')
                ->orWhere(fn (Builder $reserved) => $reserved
                    ->where('status', LeaseStatus::Reserved)
                    ->where('planned_end_date', '>', $from->toDateString()))
                ->orWhere(fn (Builder $active) => $active
                    ->where('status', LeaseStatus::Active)
                    ->whereRaw('GREATEST(planned_end_date, ?) > ?', [today()->toDateString(), $from->toDateString()])));
    }
}
