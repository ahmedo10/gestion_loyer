<?php

namespace App\Providers;

use App\Models\Building;
use App\Models\ChargeType;
use App\Models\Contract;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::enforceMorphMap([
            'user' => User::class,
            'tenant' => Tenant::class,
            'building' => Building::class,
            'property' => Property::class,
            'lease' => Lease::class,
            'contract' => Contract::class,
            'charge_type' => ChargeType::class,
            'invoice' => Invoice::class,
            'payment' => Payment::class,
            'expense' => Expense::class,
            'expense_category' => ExpenseCategory::class,
            'maintenance_request' => MaintenanceRequest::class,
            'setting' => Setting::class,
        ]);

        // En développement : erreurs sur le chargement paresseux (N+1) et les attributs inconnus
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
