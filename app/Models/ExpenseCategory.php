<?php

namespace App\Models;

use App\Support\Money;
use Database\Factories\ExpenseCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Catégorie de dépenses, avec budget mensuel facultatif.
 */
#[Fillable(['name', 'monthly_budget'])]
class ExpenseCategory extends Model
{
    /** @use HasFactory<ExpenseCategoryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monthly_budget' => 'decimal:3',
        ];
    }

    /**
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Dépenses validées du mois en cours au-delà du budget ; utilise l'agrégat « spent_this_month » s'il est chargé.
     */
    public function isOverBudget(): bool
    {
        if ($this->monthly_budget === null) {
            return false;
        }

        $spent = array_key_exists('spent_this_month', $this->getAttributes())
            ? $this->getAttributes()['spent_this_month']
            : $this->expenses()->approved()->spentThisMonth()->sum('amount');

        return Money::toMillimes($spent) > Money::toMillimes($this->monthly_budget);
    }
}
