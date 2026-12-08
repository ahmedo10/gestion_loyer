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

/**
 * Demande d'intervention (panne, réclamation) sur une chambre ou un espace commun.
 */
#[Fillable(['student_id', 'room_id', 'category', 'priority', 'title', 'description', 'status', 'handled_by', 'resolution_note', 'resolved_at'])]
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
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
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
     * « Bât. A · Ch. 12 », ou « Espace commun ».
     */
    public function locationLabel(): string
    {
        return $this->room ? $this->room->building->name.' · Ch. '.$this->room->number : 'Espace commun';
    }
}
