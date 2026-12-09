<?php

namespace App\Console\Commands;

use App\Actions\Contracts\ApplyRentRevision;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\Contract;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('loyer:apply-rent-revisions {--rattrapage : Appliquer aussi les révisions échues depuis plus de 31 jours}')]
#[Description('Applique la révision annuelle du loyer prévue au contrat à chaque date anniversaire (avenant automatique)')]
class ApplyRentRevisions extends Command
{
    /**
     * Sans --rattrapage, seuls les anniversaires des 31 derniers jours sont appliqués (tâche planifiée manquée) :
     * une révision plus ancienne reste au gérant, depuis la fiche du contrat, pour éviter une hausse rétroactive imprévue.
     */
    public function handle(ApplyRentRevision $applyRentRevision): int
    {
        $notBefore = $this->option('rattrapage') ? null : today()->subDays(31);
        $applied = 0;

        Contract::query()
            ->inForce()
            ->where('rent_increase_rate', '>', 0)
            ->whereHas('lease', fn (Builder $query) => $query->where('status', LeaseStatus::Active)->where('kind', LeaseKind::LongTerm))
            ->with(['lease', 'amendments'])
            ->each(function (Contract $contract) use ($applyRentRevision, $notBefore, &$applied): void {
                $due = array_filter($contract->dueRentRevisions(), fn ($date): bool => $notBefore === null || ! $date->isBefore($notBefore));
                if ($due === []) {
                    return;
                }

                try {
                    foreach ($applyRentRevision->handle($contract, $notBefore) as $amendment) {
                        $applied++;
                        $this->components->twoColumnDetail(
                            "{$contract->number} · avenant n° {$amendment->number} au {$amendment->effective_on->format('d/m/Y')}",
                            "{$amendment->previous_rent} → {$amendment->new_rent_amount}",
                        );
                    }
                } catch (LeasingRuleException $exception) {
                    $this->components->warn("{$contract->number} : {$exception->getMessage()}");
                }
            });

        $this->components->info($applied.' révision(s) de loyer appliquée(s).');

        return self::SUCCESS;
    }
}
