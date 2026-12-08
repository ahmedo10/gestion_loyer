<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Part d'un paiement affectée à une facture.
 */
class PaymentAllocation extends Pivot
{
    public $incrementing = true;

    protected $table = 'payment_allocations';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3',
        ];
    }
}
