<?php

namespace App\Models;

use Database\Factories\AccessIdentityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Identifiant d'une personne sur les pointeuses : PIN (ID pointeuse), badge éventuel, suspension manuelle.
 */
#[Fillable(['pin', 'holder_type', 'holder_id', 'card_number', 'is_enabled', 'suspended_reason', 'device_authorized', 'synced_at'])]
class AccessIdentity extends Model
{
    /** @use HasFactory<AccessIdentityFactory> */
    use HasFactory;

    /**
     * Premier ID pointeuse attribué ; les suivants se suivent.
     */
    public const FIRST_PIN = 1001;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'device_authorized' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function holder(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Prochain ID pointeuse libre (numérique).
     */
    public static function nextPin(): string
    {
        $highest = (int) self::query()->whereRaw("pin REGEXP '^[0-9]+$'")->selectRaw('MAX(CAST(pin AS UNSIGNED)) AS highest')->value('highest');

        return (string) max(self::FIRST_PIN, $highest + 1);
    }
}
