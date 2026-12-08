<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Souscription d'un séjour à une option ou service additionnel.
 */
#[Fillable([
    'stay_id',
    'subscription_service_id',
    'monthly_price',
    'start_date',
    'planned_end_date',
    'end_date',
    'status',
    'notes',
])]
class StaySubscription extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'monthly_price' => 'decimal:3',
            'start_date' => 'date',
            'planned_end_date' => 'date',
            'end_date' => 'date',
        ];
    }

    /**
     * @return BelongsTo<Stay, $this>
     */
    public function stay(): BelongsTo
    {
        return $this->belongsTo(Stay::class);
    }

    /**
     * @return BelongsTo<SubscriptionService, $this>
     */
    public function service(): BelongsTo
    {
        return $this->belongsTo(SubscriptionService::class, 'subscription_service_id');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
