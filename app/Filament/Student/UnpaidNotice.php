<?php

namespace App\Filament\Student;

use App\Models\Invoice;
use App\Models\Student;
use App\Support\Money;
use Filament\Schemas\Components\Callout;

/**
 * Avertissement affiché au résident qui a un loyer en retard, avec la date de blocage.
 */
class UnpaidNotice
{
    public static function make(Student $student): Callout
    {
        $overdue = Invoice::query()->whereBelongsTo($student)->overdue()->orderBy('period')->get();
        $remaining = $overdue->sum(fn (Invoice $invoice): int => Money::toMillimes($invoice->balance));
        $toBlock = $overdue->contains(fn (Invoice $invoice): bool => $invoice->isToBlock());

        return Callout::make($toBlock ? 'Loyer impayé : accès bloqué' : 'Loyer en retard')
            ->description(self::description($overdue->count(), Money::fromMillimes($remaining), $toBlock))
            ->icon($toBlock ? 'heroicon-o-no-symbol' : 'heroicon-o-exclamation-triangle')
            ->color($toBlock ? 'danger' : 'warning')
            ->visible($overdue->isNotEmpty());
    }

    private static function description(int $months, string $remaining, bool $toBlock): string
    {
        $amount = Money::format($remaining).' pour '.$months.' mois';

        return $toBlock
            ? "Vous devez {$amount}. Le jour de blocage est dépassé : réglez votre loyer à l'administration dès que possible."
            : "Vous devez {$amount}. Sans règlement avant le ".Invoice::blockDay().' du mois, votre accès sera bloqué.';
    }
}
