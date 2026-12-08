<?php

namespace App\Console\Commands;

use App\Enums\ContractStatus;
use App\Models\ActivityLog;
use App\Models\Contract;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('loyer:expire-contracts')]
#[Description('Passe en « Expiré » les contrats en vigueur dont la fin (avenants compris) est dépassée')]
class ExpireContracts extends Command
{
    public function handle(): int
    {
        $expired = Contract::query()
            ->inForce()
            ->with('amendments')
            ->get()
            ->filter(fn (Contract $contract): bool => $contract->currentEndDate()?->isBefore(today()) ?? false);

        foreach ($expired as $contract) {
            $contract->update(['status' => ContractStatus::Expired]);
            ActivityLog::record('contract.expire', $contract);
        }

        $this->components->info($expired->count().' contrat(s) expiré(s).');

        return self::SUCCESS;
    }
}
