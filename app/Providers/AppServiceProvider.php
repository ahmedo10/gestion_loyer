<?php

namespace App\Providers;

use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\Bed;
use App\Models\Building;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\MaintenanceRequest;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use App\Models\Visitor;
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
            'student' => Student::class,
            'employee' => Employee::class,
            'building' => Building::class,
            'room' => Room::class,
            'bed' => Bed::class,
            'stay' => Stay::class,
            'invoice' => Invoice::class,
            'payment' => Payment::class,
            'expense' => Expense::class,
            'expense_category' => ExpenseCategory::class,
            'access_device' => AccessDevice::class,
            'access_identity' => AccessIdentity::class,
            'visitor' => Visitor::class,
            'maintenance_request' => MaintenanceRequest::class,
            'setting' => Setting::class,
        ]);

        // En développement : erreurs sur le chargement paresseux (N+1) et les attributs inconnus
        Model::shouldBeStrict(! $this->app->isProduction());
    }
}
