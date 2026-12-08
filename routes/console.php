<?php

use Illuminate\Support\Facades\Schedule;

// Loyers du mois des locations longue durée, chaque 1er à 6 h (nécessite la tâche planifiée « php artisan schedule:run » chaque minute)
Schedule::command('loyer:generate-invoices')->monthlyOn(1, '06:00')->withoutOverlapping();
