<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Service ou option additionnelle payante pour les séjours (BUS, Réfrigérateur, TV, Climatiseur, etc.).
 */
#[Fillable(['name', 'default_monthly_price', 'description', 'is_active'])]
class SubscriptionService extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'default_monthly_price' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<StaySubscription, $this>
     */
    public function staySubscriptions(): HasMany
    {
        return $this->hasMany(StaySubscription::class);
    }
}
