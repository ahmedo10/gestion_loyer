<?php

namespace App\Actions\Leasing;

use App\Enums\LeaseKind;
use App\Enums\PropertyStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\Lease;
use App\Models\Property;
use Illuminate\Support\Carbon;

/**
 * Règles communes à la création et à la modification d'une location : bien proposé dans cette formule,
 * dates cohérentes et période libre. À appeler dans une transaction, le bien verrouillé.
 */
class EnsurePropertyIsFree
{
    /**
     * @throws LeasingRuleException
     */
    public function handle(Property $property, LeaseKind $kind, Carbon $from, ?Carbon $until, ?Lease $ignore = null): void
    {
        if ($property->status !== PropertyStatus::Available) {
            throw new LeasingRuleException('Ce bien n\'est pas proposé à la location ('.$property->status->getLabel().').');
        }
        if (! $property->rental_mode->allows($kind)) {
            throw new LeasingRuleException('Ce bien n\'est pas proposé en '.mb_strtolower($kind->getLabel()).'.');
        }
        if ($kind === LeaseKind::ShortTerm && $until === null) {
            throw new LeasingRuleException('Indiquez la date de retour d\'une location courte durée.');
        }
        if ($until !== null && $until->lte($from)) {
            throw new LeasingRuleException('La date de fin doit être postérieure à la date de début.');
        }

        $conflict = Lease::query()
            ->whereBelongsTo($property)
            ->overlapping($from, $until)
            ->when($ignore, fn ($query) => $query->whereKeyNot($ignore->getKey()))
            ->with('tenant')
            ->orderBy('start_date')
            ->first();

        if ($conflict !== null) {
            $period = 'du '.$conflict->start_date->format('d/m/Y').($conflict->planned_end_date ? ' au '.$conflict->planned_end_date->format('d/m/Y') : ', sans fin prévue');

            throw new LeasingRuleException("Ce bien est déjà loué ou réservé sur cette période ({$conflict->tenant->full_name}, {$period}).");
        }
    }
}
