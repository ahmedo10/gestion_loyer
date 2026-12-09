<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rattache une dépense à l'intervention de maintenance qui l'a occasionnée,
     * et ajoute le bien concerné au journal de caisse.
     */
    public function up(): void
    {
        Schema::table('expenses', function (Blueprint $table) {
            $table->foreignId('maintenance_request_id')->nullable()->after('property_id')->constrained()->nullOnDelete();
        });

        $this->createView(withProperty: true);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->createView(withProperty: false);

        Schema::table('expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('maintenance_request_id');
        });
    }

    private function createView(bool $withProperty): void
    {
        $paymentProperty = $withProperty ? ', NULL AS property_id, NULL AS property_label' : '';
        $expenseProperty = $withProperty
            ? ", e.property_id AS property_id, CASE WHEN pr.id IS NULL THEN NULL ELSE CONCAT(pr.reference, ' · ', pr.name) END AS property_label"
            : '';
        $expenseJoin = $withProperty ? 'LEFT JOIN properties pr ON pr.id = e.property_id' : '';
        $expenseLabel = $withProperty ? 'COALESCE(e.description, c.name)' : 'e.description';
        $expenseParty = $withProperty ? "COALESCE(e.supplier, c.name, 'Dépense')" : "COALESCE(c.name, 'Dépense')";

        DB::statement("
            CREATE OR REPLACE VIEW cash_movements AS
            SELECT
                CONCAT('in_', p.id) AS id,
                'in' AS type,
                p.receipt_number AS reference,
                p.amount AS amount,
                p.paid_at AS occurred_at,
                COALESCE(p.reference, 'Paiement loyer') AS label,
                COALESCE(t.company_name, TRIM(CONCAT(COALESCE(t.first_name, ''), ' ', t.last_name)), 'Locataire') AS party,
                t.id AS tenant_id,
                u.name AS operator_name
                {$paymentProperty}
            FROM payments p
            LEFT JOIN tenants t ON t.id = p.tenant_id
            LEFT JOIN users u ON u.id = p.received_by
            WHERE p.cancelled_at IS NULL AND p.method = 'cash'

            UNION ALL

            SELECT
                CONCAT('out_', e.id) AS id,
                'out' AS type,
                CONCAT('DÉP-', e.id) AS reference,
                e.amount AS amount,
                CAST(CONCAT(e.spent_on, ' 12:00:00') AS DATETIME) AS occurred_at,
                {$expenseLabel} AS label,
                {$expenseParty} AS party,
                NULL AS tenant_id,
                u.name AS operator_name
                {$expenseProperty}
            FROM expenses e
            LEFT JOIN expense_categories c ON c.id = e.expense_category_id
            LEFT JOIN users u ON u.id = e.created_by
            {$expenseJoin}
            WHERE e.status = 'approved'
        ");
    }
};
