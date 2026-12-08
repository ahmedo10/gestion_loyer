<?php

namespace App\Models;

use App\Enums\AmendmentKind;
use Database\Factories\ContractAmendmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Avenant n° X d'un contrat : révision du loyer, prolongation ou autre modification, avec les valeurs d'avant.
 */
#[Fillable([
    'contract_id', 'number', 'kind', 'effective_on', 'previous_rent', 'new_rent_amount', 'previous_end_date',
    'new_end_date', 'description', 'description_ar', 'signed_on', 'created_by',
])]
class ContractAmendment extends Model
{
    /** @use HasFactory<ContractAmendmentFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AmendmentKind::class,
            'effective_on' => 'date',
            'previous_rent' => 'decimal:3',
            'new_rent_amount' => 'decimal:3',
            'previous_end_date' => 'date',
            'new_end_date' => 'date',
            'signed_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
