<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Paramètre du foyer (clé / valeur), mis en cache.
 */
#[Fillable(['name', 'value'])]
class Setting extends Model
{
    public const DEFAULTS = [
        'foyer_name' => 'Foyer Étudiant',
        'currency' => 'DT',
        'default_deposit' => '200',
        'meal_monthly_fee' => '150',
        'invoice_due_day' => '5',
        'billing_prorata' => '1',
        'billing_month_start_day' => '1',
        'curfew_time' => '23:00',
        'block_access_if_unpaid' => '1',
        'unpaid_block_day' => '10',
        'student_space_enabled' => '0',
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
