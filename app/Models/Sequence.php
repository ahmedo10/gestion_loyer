<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Compteur sans trou, incrémenté sous verrou de ligne (numéros de reçus...).
 */
#[Fillable(['name', 'value'])]
class Sequence extends Model
{
    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * Valeur suivante du compteur ; doit être appelée dans la transaction qui l'utilise
     * pour qu'une annulation ne laisse pas de trou.
     */
    public static function next(string $name): int
    {
        DB::table('sequences')->insertOrIgnore(['name' => $name, 'value' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $sequence = self::query()->lockForUpdate()->findOrFail($name);
        $sequence->increment('value');

        return (int) $sequence->value;
    }
}
