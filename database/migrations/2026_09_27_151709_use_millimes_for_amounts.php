<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Montants en dinars tunisiens : trois décimales (millimes).
 */
return new class extends Migration
{
    /**
     * @var array<string, array<int, string>>
     */
    private array $columns = [
        'rooms' => ['monthly_fee'],
        'stays' => ['monthly_fee', 'deposit', 'deposit_returned'],
        'invoices' => ['amount', 'paid_amount'],
        'payments' => ['amount'],
        'payment_allocations' => ['amount'],
        'expense_categories' => ['monthly_budget'],
        'expenses' => ['amount'],
    ];

    /**
     * Colonnes qui acceptent NULL ; les autres attributs d'origine doivent être redéclarés avec change().
     *
     * @var array<int, string>
     */
    private array $nullable = ['stays.deposit_returned', 'expense_categories.monthly_budget'];

    /**
     * @var array<int, string>
     */
    private array $defaultZero = ['rooms.monthly_fee', 'stays.monthly_fee', 'stays.deposit', 'invoices.paid_amount'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->resize(12, 3);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->resize(10, 2);
    }

    private function resize(int $total, int $places): void
    {
        foreach ($this->columns as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName, $columns, $total, $places): void {
                foreach ($columns as $column) {
                    $definition = $table->decimal($column, $total, $places);
                    if (in_array("{$tableName}.{$column}", $this->nullable, true)) {
                        $definition->nullable();
                    }
                    if (in_array("{$tableName}.{$column}", $this->defaultZero, true)) {
                        $definition->default(0);
                    }
                    $definition->change();
                }
            });
        }
    }
};
