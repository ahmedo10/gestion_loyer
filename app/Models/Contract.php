<?php

namespace App\Models;

use App\Enums\AmendmentKind;
use App\Enums\ContractLanguage;
use App\Enums\ContractStatus;
use App\Enums\LeaseKind;
use App\Support\Money;
use Database\Factories\ContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Contrat de location d'une location : conditions reprises de la location à sa création, texte figé à la signature,
 * légalisation des signatures et enregistrement à la recette des finances.
 * Les transitions passent par App\Actions\Contracts\*.
 */
#[Fillable([
    'lease_id', 'renewed_from_id', 'number', 'status', 'language', 'start_date', 'end_date', 'rent_amount', 'rent_increase_rate', 'deposit',
    'special_clauses', 'special_clauses_ar', 'signed_on', 'signed_content', 'legalized_on', 'legalization_office',
    'legalization_number', 'registered_on', 'registration_office', 'registration_number', 'registration_fees',
    'terminated_on', 'termination_reason', 'notes', 'created_by',
])]
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ContractStatus::class,
            'language' => ContractLanguage::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'rent_amount' => 'decimal:3',
            'rent_increase_rate' => 'decimal:2',
            'deposit' => 'decimal:3',
            'signed_on' => 'date',
            'signed_content' => 'array',
            'legalized_on' => 'date',
            'registered_on' => 'date',
            'registration_fees' => 'decimal:3',
            'terminated_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Lease, $this>
     */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /**
     * Contrat précédent, quand celui-ci le renouvelle.
     *
     * @return BelongsTo<Contract, $this>
     */
    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'renewed_from_id');
    }

    /**
     * Contrat qui renouvelle celui-ci.
     *
     * @return HasOne<Contract, $this>
     */
    public function renewal(): HasOne
    {
        return $this->hasOne(self::class, 'renewed_from_id');
    }

    /**
     * @return HasMany<ContractAmendment, $this>
     */
    public function amendments(): HasMany
    {
        return $this->hasMany(ContractAmendment::class)->orderBy('number');
    }

    /**
     * @return HasMany<ContractDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(ContractDocument::class)->latest();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @param  Builder<Contract>  $query
     */
    public function scopeInForce(Builder $query): void
    {
        $query->whereIn('status', ContractStatus::inForce());
    }

    /**
     * Contrats en vigueur dont la fin (avenants de prolongation compris) tombe dans les prochains jours.
     *
     * @param  Builder<Contract>  $query
     */
    public function scopeExpiringWithin(Builder $query, int $days): void
    {
        $query->inForce()->whereRaw(
            'COALESCE((SELECT MAX(a.new_end_date) FROM contract_amendments a WHERE a.contract_id = contracts.id), contracts.end_date) BETWEEN ? AND ?',
            [today()->toDateString(), today()->addDays($days)->toDateString()],
        );
    }

    public function isDraft(): bool
    {
        return $this->status === ContractStatus::Draft;
    }

    /**
     * Loyer en vigueur : celui du dernier avenant qui l'a révisé, sinon celui du contrat.
     */
    public function currentRent(): string
    {
        return (string) ($this->latestAmendmentValue('new_rent_amount') ?? $this->rent_amount);
    }

    /**
     * Fin en vigueur : celle du dernier avenant de prolongation, sinon celle du contrat (null = sans fin prévue).
     */
    public function currentEndDate(): ?Carbon
    {
        return $this->latestAmendmentValue('new_end_date') ?? $this->end_date;
    }

    /**
     * Le contrat prévoit-il une révision annuelle du loyer (location longue durée, taux positif) ?
     */
    public function hasRentRevision(): bool
    {
        return (float) $this->rent_increase_rate > 0 && $this->lease?->kind === LeaseKind::LongTerm;
    }

    /**
     * Loyer majoré du taux de révision, arrondi au millime.
     */
    public function revisedRent(float|int|string $rent): string
    {
        return Money::fromMillimes((int) round(Money::toMillimes($rent) * (1 + (float) $this->rent_increase_rate / 100)));
    }

    /**
     * Dates anniversaires échues (jusqu'à $asOf, aujourd'hui par défaut) dont la révision n'a pas encore été appliquée,
     * de la plus ancienne à la plus récente. Une révision appliquée est un avenant de révision du loyer daté de l'anniversaire.
     *
     * @return list<Carbon>
     */
    public function dueRentRevisions(?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? today())->copy()->startOfDay();

        return array_values(array_filter(
            $this->rentRevisionDates($asOf),
            fn (Carbon $date): bool => ! $this->hasRevisionOn($date),
        ));
    }

    /**
     * Prochaine date anniversaire de révision, après aujourd'hui, dans la durée du contrat (null : aucune).
     */
    public function nextRentRevision(): ?Carbon
    {
        if (! $this->hasRentRevision()) {
            return null;
        }

        $end = $this->currentEndDate();
        for ($years = 1; ; $years++) {
            $date = $this->start_date->copy()->addYearsNoOverflow($years);
            if ($end !== null && $date->isAfter($end)) {
                return null;
            }
            if ($date->isAfter(today()) && ! $this->hasRevisionOn($date)) {
                return $date;
            }
        }
    }

    /**
     * @return list<Carbon>
     */
    private function rentRevisionDates(Carbon $until): array
    {
        if (! $this->hasRentRevision()) {
            return [];
        }

        $end = $this->currentEndDate();
        $dates = [];
        for ($years = 1; ; $years++) {
            $date = $this->start_date->copy()->addYearsNoOverflow($years);
            if ($date->isAfter($until) || ($end !== null && $date->isAfter($end))) {
                return $dates;
            }
            $dates[] = $date;
        }
    }

    private function hasRevisionOn(Carbon $date): bool
    {
        return $this->amendments->contains(fn (ContractAmendment $amendment): bool => $amendment->kind === AmendmentKind::RentChange
            && $amendment->effective_on->isSameDay($date));
    }

    /**
     * Le texte imprimé est-il figé (contrat signé) dans cette langue ?
     */
    public function hasFrozenText(ContractLanguage $language): bool
    {
        return is_array($this->signed_content[$language->value] ?? null);
    }

    private function latestAmendmentValue(string $column): mixed
    {
        $kind = $column === 'new_rent_amount' ? AmendmentKind::RentChange : AmendmentKind::Extension;

        return $this->amendments
            ->filter(fn (ContractAmendment $amendment): bool => $amendment->kind === $kind && $amendment->{$column} !== null)
            ->last()
            ?->{$column};
    }
}
