<?php

namespace App\Models;

use App\Enums\BedStatus;
use App\Enums\RoomStatus;
use Database\Factories\BedFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['room_id', 'label', 'status'])]
class Bed extends Model
{
    /** @use HasFactory<BedFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => BedStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return HasMany<Stay, $this>
     */
    public function stays(): HasMany
    {
        return $this->hasMany(Stay::class);
    }

    /**
     * Séjour en cours sur ce lit (colonne générée active_bed_id, unique).
     *
     * @return HasOne<Stay, $this>
     */
    public function activeStay(): HasOne
    {
        return $this->hasOne(Stay::class, 'active_bed_id');
    }

    /**
     * Lits pouvant recevoir un résident : en service, dans une chambre disponible, sans occupant.
     *
     * @param  Builder<Bed>  $query
     */
    public function scopeFree(Builder $query): void
    {
        $query->where('status', BedStatus::Active)
            ->whereHas('room', fn (Builder $q) => $q->where('status', RoomStatus::Available))
            ->whereDoesntHave('activeStay');
    }

    /**
     * « Bâtiment A · Ch. 101 · lit B » (nécessite room.building chargé).
     *
     * @return Attribute<string, never>
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn (): string => sprintf(
            '%s · Ch. %s · lit %s',
            $this->room->building->name,
            $this->room->number,
            $this->label,
        ));
    }
}
