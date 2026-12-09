<?php

namespace App\Models;

use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use Database\Factories\MaintenanceRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Demande d'intervention (panne, réparation, réclamation) sur un bien ou d'ordre général.
 */
#[Fillable(['tenant_id', 'property_id', 'category', 'priority', 'title', 'description', 'status', 'handled_by', 'resolution_note', 'resolved_at'])]
class MaintenanceRequest extends Model
{
    /** @use HasFactory<MaintenanceRequestFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => MaintenanceCategory::class,
            'priority' => MaintenancePriority::class,
            'status' => MaintenanceStatus::class,
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Membre du personnel qui a pris en charge, résolu ou rejeté la demande.
     *
     * @return BelongsTo<User, $this>
     */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    /**
     * Dépenses occasionnées par l'intervention (main-d'œuvre, pièces…).
     *
     * @return HasMany<Expense, $this>
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    /**
     * Demandes non clôturées : ouvertes ou en cours.
     *
     * @param  Builder<MaintenanceRequest>  $query
     */
    public function scopeUnresolved(Builder $query): void
    {
        $query->whereIn('status', [MaintenanceStatus::Open, MaintenanceStatus::InProgress]);
    }

    public function isClosed(): bool
    {
        return in_array($this->status, [MaintenanceStatus::Resolved, MaintenanceStatus::Rejected], true);
    }

    /**
     * « APP-0003 · Appartement Lafayette », ou « Général ».
     */
    public function locationLabel(): string
    {
        return $this->property?->displayName() ?? 'Général';
    }
}
