<?php

namespace App\Models;

use App\Enums\ExpenseStatus;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dépense, soumise à validation ; rattachée à un bien pour suivre sa rentabilité, ou générale.
 */
#[Fillable(['expense_category_id', 'property_id', 'maintenance_request_id', 'amount', 'spent_on', 'supplier', 'description', 'attachment_path', 'status', 'created_by', 'reviewed_by', 'reviewed_at', 'rejection_reason', 'cash_register_session_id'])]
class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ExpenseStatus::class,
            'amount' => 'decimal:3',
            'spent_on' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Intervention de maintenance qui a occasionné la dépense.
     *
     * @return BelongsTo<MaintenanceRequest, $this>
     */
    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Gérant ayant validé ou refusé la dépense.
     *
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * @param  Builder<Expense>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', ExpenseStatus::Approved);
    }

    /**
     * @param  Builder<Expense>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->where('status', ExpenseStatus::Pending);
    }

    /**
     * @param  Builder<Expense>  $query
     */
    public function scopeSpentThisMonth(Builder $query): void
    {
        $query->whereBetween('spent_on', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
    }
}
