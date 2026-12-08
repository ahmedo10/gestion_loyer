<?php

namespace App\Models;

use App\Enums\BedStatus;
use App\Enums\RoomStatus;
use Database\Factories\RoomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable(['building_id', 'number', 'floor', 'capacity', 'monthly_fee', 'status', 'notes'])]
class Room extends Model
{
    /** @use HasFactory<RoomFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => RoomStatus::class,
            'monthly_fee' => 'decimal:3',
            'floor' => 'integer',
            'capacity' => 'integer',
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
     * @return HasMany<Bed, $this>
     */
    public function beds(): HasMany
    {
        return $this->hasMany(Bed::class)->orderBy('label');
    }

    /**
     * @return HasManyThrough<Stay, Bed, $this>
     */
    public function stays(): HasManyThrough
    {
        return $this->hasManyThrough(Stay::class, Bed::class);
    }

    /**
     * Ajoute le nombre de lits en service et de lits occupés (beds_in_service, beds_occupied).
     *
     * @param  Builder<Room>  $query
     */
    public function scopeWithOccupancy(Builder $query): void
    {
        $query->withCount([
            'beds as beds_in_service' => fn (Builder $q) => $q->where('status', BedStatus::Active),
            'beds as beds_occupied' => fn (Builder $q) => $q->has('activeStay'),
        ]);
    }

    public function floorLabel(): string
    {
        return match (true) {
            $this->floor === 0 => 'Rez-de-chaussée',
            $this->floor < 0 => 'Sous-sol '.abs($this->floor),
            default => 'Étage '.$this->floor,
        };
    }
}
