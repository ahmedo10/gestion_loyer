<?php

namespace Database\Seeders;

use App\Models\ChargeType;
use App\Models\ExpenseCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Données de référence de la gestion locative (sans compte utilisateur : voir php artisan loyer:create-admin).
     */
    public function run(): void
    {
        foreach ([
            'Entretien et réparations', 'Taxes et impôts', 'Assurances', 'Syndic et copropriété',
            'Électricité et eau', 'Ménage et linge', 'Véhicules et matériel', 'Frais bancaires',
            'Honoraires', 'Divers',
        ] as $name) {
            ExpenseCategory::query()->firstOrCreate(['name' => $name]);
        }

        foreach ([
            'Syndic' => [40, 'Charges de copropriété refacturées chaque mois'],
            'Eau' => [25, 'Forfait mensuel de consommation d\'eau'],
            'Parking' => [50, 'Place de parking ou garage'],
            'Internet' => [45, 'Accès fibre fourni avec le logement'],
            'Ménage de fin de séjour' => [60, 'Forfait ménage d\'une location courte durée'],
        ] as $name => [$amount, $description]) {
            ChargeType::query()->firstOrCreate(['name' => $name], ['default_amount' => $amount, 'description' => $description]);
        }
    }
}
