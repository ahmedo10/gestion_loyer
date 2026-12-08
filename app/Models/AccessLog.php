<?php

namespace App\Models;

use App\Enums\AccessDirection;
use Database\Factories\AccessLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Passage enregistré par un terminal (ou saisi manuellement à l'accueil).
 */
#[Fillable(['access_device_id', 'pin', 'holder_type', 'holder_id', 'direction', 'verify_mode', 'granted', 'occurred_at', 'source', 'recorded_by'])]
class AccessLog extends Model
{
    /** @use HasFactory<AccessLogFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => AccessDirection::class,
            'granted' => 'boolean',
            'occurred_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AccessDevice, $this>
     */
    public function device(): BelongsTo
    {
        return $this->belongsTo(AccessDevice::class, 'access_device_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function holder(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /**
     * Fin de la nuit : un retour avant cette heure compte encore comme tardif.
     */
    public const NIGHT_END = '05:00:00';

    /**
     * Entrées entre l'heure du couvre-feu et la fin de la nuit.
     *
     * @param  Builder<AccessLog>  $query
     */
    public function scopeAfterCurfew(Builder $query): void
    {
        $curfew = Carbon::parse((string) Setting::valueOf('curfew_time'))->format('H:i:s');

        $query->where('direction', AccessDirection::In)
            ->where(fn (Builder $q) => $q
                ->whereTime('occurred_at', '>=', $curfew)
                ->orWhereTime('occurred_at', '<', self::NIGHT_END));
    }

    public function isAfterCurfew(): bool
    {
        if ($this->direction !== AccessDirection::In) {
            return false;
        }
        $time = $this->occurred_at->format('H:i:s');

        return $time >= Carbon::parse((string) Setting::valueOf('curfew_time'))->format('H:i:s') || $time < self::NIGHT_END;
    }
}
