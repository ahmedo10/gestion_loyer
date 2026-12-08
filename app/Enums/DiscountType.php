<?php

namespace App\Enums;

use App\Support\Money;
use Filament\Support\Contracts\HasLabel;

/**
 * Remise exprimée en pourcentage d'une base ou en montant fixe (plafonné à la base).
 */
enum DiscountType: string implements HasLabel
{
    case Percent = 'percent';
    case Amount = 'amount';

    public function getLabel(): string
    {
        return match ($this) {
            self::Percent => 'Pourcentage',
            self::Amount => 'Montant fixe',
        };
    }

    /**
     * Montant de la remise en millimes, jamais supérieur à la base.
     */
    public function millimesOf(int $baseMillimes, float|int|string $value): int
    {
        $discount = match ($this) {
            self::Percent => (int) round($baseMillimes * (float) $value / 100),
            self::Amount => Money::toMillimes($value),
        };

        return max(0, min($baseMillimes, $discount));
    }

    /**
     * « 10 % » ou « 50.000 DT ».
     */
    public function describe(float|int|string $value): string
    {
        return match ($this) {
            self::Percent => rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.')."\u{00A0}%",
            self::Amount => Money::format($value),
        };
    }
}
