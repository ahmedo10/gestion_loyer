<?php

namespace App\Console\Commands;

use App\Actions\Access\SyncAccessRights;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('foyer:sync-access {--force : Renvoyer tous les droits, même inchangés}')]
#[Description('Met à jour les droits d\'accès des résidents sur les pointeuses (impayés, départs, suspensions)')]
class SyncAccessCommand extends Command
{
    public function handle(SyncAccessRights $syncAccessRights): int
    {
        $count = $syncAccessRights->handle(force: (bool) $this->option('force'));

        $this->components->info("{$count} commande(s) mise(s) en file pour les pointeuses.");

        return self::SUCCESS;
    }
}
