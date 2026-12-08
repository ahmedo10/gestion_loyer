<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Paramètre de l'application (clé / valeur), mis en cache.
 */
#[Fillable(['name', 'value'])]
class Setting extends Model
{
    public const DEFAULTS = [
        'business_name' => 'Gestion de loyer',
        'currency' => 'DT',
        'invoice_due_day' => '5',
        'billing_prorata' => '1',
        'billing_month_start_day' => '1',
        'booking_due_days' => '0',
    ];

    private const CACHE_KEY = 'settings';

    protected $primaryKey = 'name';

    protected $keyType = 'string';

    public $incrementing = false;

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget(self::CACHE_KEY));
        static::deleted(fn () => Cache::forget(self::CACHE_KEY));
    }

    public static function valueOf(string $name): ?string
    {
        $values = Cache::rememberForever(self::CACHE_KEY, fn (): array => self::query()->pluck('value', 'name')->all());

        return $values[$name] ?? self::DEFAULTS[$name] ?? null;
    }

    public static function put(string $name, ?string $value): void
    {
        self::updateOrCreate(['name' => $name], ['value' => $value]);
    }

    /**
     * Paramètre enregistré en JSON (liste ou objet) ; null si absent ou illisible.
     *
     * @return array<array-key, mixed>|null
     */
    public static function listOf(string $name): ?array
    {
        $decoded = json_decode((string) self::valueOf($name), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    public static function putList(string $name, array $value): void
    {
        self::put($name, json_encode(array_values($value), JSON_UNESCAPED_UNICODE));
    }
}
