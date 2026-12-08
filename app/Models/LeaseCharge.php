<?php

namespace App\Models;

use Database\Factories\LeaseChargeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Charge appliquée à une location : chaque mois en longue durée, une fois (forfait) en courte durée.
 */
#[Fillable(['lease_id', 'charge_type_id', 'amount', 'start_date', 'end_date', 'status', 'notes'])]
class LeaseCharge extends Model
{
    /** @use HasFactory<LeaseChargeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3',
            'start_date' => 'date',
            'end_date' => 'date',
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
     * @return BelongsTo<ChargeType, $this>
     */
    public function chargeType(): BelongsTo
    {
        return $this->belongsTo(ChargeType::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
