<?php

use Illuminate\Support\Facades\Schedule;

// Factures du mois, chaque 1er à 6 h (nécessite la tâche planifiée « php artisan schedule:run » chaque minute)
Schedule::command('foyer:generate-invoices')->monthlyOn(1, '06:00')->withoutOverlapping();

// Droits d'accès aux pointeuses : un loyer qui passe « à bloquer », un départ ou un paiement change les droits
Schedule::command('foyer:sync-access')->everyFiveMinutes()->withoutOverlapping();
