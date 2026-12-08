<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Number;

/**
 * Montants en dinars tunisiens : trois décimales (millimes), point décimal, espace entre les milliers (1 250.500 DT).
 */
class Money
{
    /**
     * Plafonds de saisie : au-delà, il s'agit presque sûrement d'une erreur de frappe.
     */
    public const MAX_RENT = 100000;

    public const MAX_DAILY_RATE = 20000;

    public const MAX_DEPOSIT = 300000;

    public const MAX_PAYMENT = 1000000;

    public const MAX_INVOICE_LINE = 300000;

    public const MAX_EXPENSE = 500000;

    public const MAX_MONTHLY_BUDGET = 100000;

    public static function format(float|int|string|null $amount): ?string
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        return self::number($amount)."\u{00A0}".self::currency();
    }

    /**
     * Montant sans devise : 1 250.500
     */
    public static function number(float|int|string $amount): string
    {
        return number_format(self::toMillimes($amount) / 1000, 3, '.', "\u{00A0}");
    }

    /**
     * Montant en toutes lettres pour les reçus : « Mille deux cent cinquante dinars et 500 millimes ».
     */
    public static function words(float|int|string $amount): string
    {
        $millimes = self::toMillimes($amount);
        $dinars = intdiv($millimes, 1000);
        $rest = $millimes % 1000;

        $words = ucfirst(Number::spell($dinars, locale: 'fr')).($dinars > 1 ? ' dinars' : ' dinar');

        return $rest > 0 ? "{$words} et {$rest} millimes" : $words;
    }

    public static function currency(): string
    {
        return (string) Setting::valueOf('currency');
    }

    /**
     * Les calculs se font en millimes entiers pour éviter les erreurs d'arrondi des flottants.
     */
    public static function toMillimes(float|int|string|null $amount): int
    {
        return (int) round(((float) $amount) * 1000);
    }

    public static function fromMillimes(int $millimes): string
    {
        return number_format($millimes / 1000, 3, '.', '');
    }
}
