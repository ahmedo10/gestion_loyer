<?php

namespace App\Models;

use Database\Factories\ChargeTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Charge ou service facturable en plus du loyer : syndic, eau, électricité, ménage, assurance, chauffeur…
 */
#[Fillable(['name', 'default_amount', 'description', 'is_active'])]
class ChargeType extends Model
{
    /** @use HasFactory<ChargeTypeFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'default_amount' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<LeaseCharge, $this>
     */
    public function leaseCharges(): HasMany
    {
        return $this->hasMany(LeaseCharge::class);
    }
}
