<?php

use Illuminate\Support\Facades\Schedule;

// Loyers du mois des locations longue durée, chaque 1er à 6 h (nécessite la tâche planifiée « php artisan schedule:run » chaque minute)
Schedule::command('loyer:generate-invoices')->monthlyOn(1, '06:00')->withoutOverlapping();

// Contrats arrivés à échéance sans renouvellement ni résiliation, chaque nuit
Schedule::command('loyer:expire-contracts')->dailyAt('01:00')->withoutOverlapping();
