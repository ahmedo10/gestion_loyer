<?php

namespace App\Models;

use App\Enums\AccessDirection;
use App\Enums\DevicePurpose;
use Database\Factories\AccessDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Terminal (accès et/ou pointage), identifié par son numéro de série.
 */
#[Fillable(['serial_number', 'name', 'location', 'building_id', 'floor', 'purpose', 'direction', 'ip_address', 'last_seen_at', 'last_report', 'last_report_at', 'attlog_stamp', 'is_active'])]
class AccessDevice extends Model
{
    /** @use HasFactory<AccessDeviceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => DevicePurpose::class,
            'direction' => AccessDirection::class,
            'floor' => 'integer',
            'last_seen_at' => 'datetime',
            'last_report' => 'array',
            'last_report_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Building, $this>
     */
    public function building(): BelongsTo
    {
        return $this->belongsTo(Building::class);
    }

    /**
     * @return HasMany<AccessLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(AccessLog::class);
    }

    /**
     * @return HasMany<DeviceCommand, $this>
     */
    public function commands(): HasMany
    {
        return $this->hasMany(DeviceCommand::class);
    }

    /**
     * Une pointeuse interroge le serveur toutes les quelques secondes : sans nouvelles depuis 5 minutes, elle est hors ligne.
     */
    public function isOnline(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->greaterThan(now()->subMinutes(5));
    }

    /**
     * Accès général (porte principale, etc.) sans restriction d'étage ni de bâtiment.
     */
    public function isGeneralAccess(): bool
    {
        return $this->floor === null && $this->building_id === null;
    }

    /**
     * Vérifie si le périmètre de cette pointeuse autorise ce résident selon sa chambre actuelle.
     */
    public function allowsStudent(Student $student): bool
    {
        if ($this->isGeneralAccess()) {
            return true;
        }

        $stay = $student->relationLoaded('activeStay')
            ? $student->activeStay
            : $student->activeStay()->with('bed.room')->first();

        $room = $stay?->bed?->room;
        if ($room === null) {
            return false;
        }

        if ($this->building_id !== null && $room->building_id !== $this->building_id) {
            return false;
        }

        if ($this->floor !== null && $room->floor !== $this->floor) {
            return false;
        }

        return true;
    }

    /**
     * Libellé humain du périmètre de la pointeuse.
     */
    public function scopeLabel(): string
    {
        if ($this->isGeneralAccess()) {
            return 'Accès général (Tous)';
        }

        $parts = [];
        if ($this->building) {
            $parts[] = $this->building->name;
        }
        if ($this->floor !== null) {
            $parts[] = match ($this->floor) {
                0 => 'RDC',
                1 => '1er étage',
                default => "{$this->floor}ème étage",
            };
        }

        return implode(' · ', $parts);
    }

    /**
     * Pointeuses actives qui contrôlent les accès (et reçoivent donc les droits des résidents).
     *
     * @param  Builder<AccessDevice>  $query
     */
    public function scopeControllingAccess(Builder $query): void
    {
        $query->where('is_active', true)->whereIn('purpose', [DevicePurpose::Access, DevicePurpose::Both]);
    }
}
