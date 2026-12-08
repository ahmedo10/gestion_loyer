<?php

namespace App\Models;

use App\Actions\Billing\BuildCashReport;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Session de caisse : ouverture avec fond de caisse, suivi des encaissements/dépenses,
 * et clôture avec calcul de l'écart physique.
 */
#[Fillable([
    'status',
    'opened_by',
    'opened_at',
    'opening_amount',
    'closed_by',
    'closed_at',
    'total_cash_in',
    'total_cash_out',
    'expected_amount',
    'closing_amount',
    'discrepancy',
    'notes',
])]
class CashRegisterSession extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_amount' => 'decimal:3',
            'total_cash_in' => 'decimal:3',
            'total_cash_out' => 'decimal:3',
            'expected_amount' => 'decimal:3',
            'closing_amount' => 'decimal:3',
            'discrepancy' => 'decimal:3',
        ];
    }

    public function openedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function closedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public static function currentOpenSession(): ?self
    {
        return static::where('status', 'open')->latest('opened_at')->first();
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * Totaux de la session : mêmes règles que l'arrêté de caisse imprimé.
     *
     * @return array{cash_in: float, cash_out: float, expected: float}
     */
    public function calculateLiveTotals(): array
    {
        return app(BuildCashReport::class)->totals($this);
    }
}
