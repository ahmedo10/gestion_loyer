<?php

namespace Database\Seeders;

use App\Models\ExpenseCategory;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Données de référence du foyer (sans compte utilisateur : voir php artisan foyer:create-admin).
     */
    public function run(): void
    {
        foreach ([
            'Électricité', 'Eau', 'Gaz', 'Internet', 'Entretien et réparations',
            'Produits d\'entretien', 'Alimentation', 'Salaires', 'Fournitures', 'Divers',
        ] as $name) {
            ExpenseCategory::query()->firstOrCreate(['name' => $name]);
        }
    }
}
