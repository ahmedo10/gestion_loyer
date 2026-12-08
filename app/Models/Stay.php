<?php

namespace App\Models;

use App\Enums\StayStatus;
use Database\Factories\StayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Séjour d'un résident : demande (sans lit), occupation d'un lit, puis fin.
 * Les transitions passent par App\Actions\Housing\* pour garantir les règles métier.
 */
#[Fillable([
    'student_id', 'bed_id', 'status', 'start_date', 'planned_end_date', 'end_date',
    'monthly_fee', 'deposit', 'deposit_returned', 'with_meals', 'notes', 'created_by',
])]
class Stay extends Model
{
    /** @use HasFactory<StayFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => StayStatus::class,
            'start_date' => 'date',
            'planned_end_date' => 'date',
            'end_date' => 'date',
            'monthly_fee' => 'decimal:3',
            'deposit' => 'decimal:3',
            'deposit_returned' => 'decimal:3',
            'with_meals' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Bed, $this>
     */
    public function bed(): BelongsTo
    {
        return $this->belongsTo(Bed::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /**
     * @return HasMany<StaySubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(StaySubscription::class);
    }

    /**
     * Options et services actifs souscrits pour ce séjour.
     */
    public function activeSubscriptions(): HasMany
    {
        return $this->hasMany(StaySubscription::class)->where('status', 'active');
    }

    /**
     * @param  Builder<Stay>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', StayStatus::Active);
    }

    /**
     * @param  Builder<Stay>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', StayStatus::Pending);
    }
}
