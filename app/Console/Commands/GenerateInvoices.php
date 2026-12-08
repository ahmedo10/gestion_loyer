<?php

namespace App\Console\Commands;

use App\Actions\Billing\GenerateMonthlyInvoices;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

#[Signature('loyer:generate-invoices {month? : Mois au format AAAA-MM (mois courant par défaut)}')]
#[Description('Génère les factures mensuelles des locations longue durée')]
class GenerateInvoices extends Command
{
    public function handle(GenerateMonthlyInvoices $generateMonthlyInvoices): int
    {
        $month = $this->argument('month');
        if ($month !== null && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            $this->error('Le mois doit être au format AAAA-MM, par exemple 2026-10.');

            return self::FAILURE;
        }

        $start = $month ? Carbon::createFromFormat('Y-m-d', $month.'-01') : now()->startOfMonth();
        $count = $generateMonthlyInvoices->handle($start);

        $this->components->info("{$count} facture(s) créée(s) pour ".$start->format('m/Y').'.');

        return self::SUCCESS;
    }
}
