<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            CREATE OR REPLACE VIEW cash_movements AS
            SELECT 
                CONCAT('in_', p.id) AS id,
                'in' AS type,
                p.receipt_number AS reference,
                p.amount AS amount,
                p.paid_at AS occurred_at,
                COALESCE(p.reference, 'Paiement loyer') AS label,
                COALESCE(CONCAT(s.first_name, ' ', s.last_name), 'Résidente') AS party,
                s.id AS student_id,
                u.name AS operator_name
            FROM payments p
            LEFT JOIN students s ON s.id = p.student_id
            LEFT JOIN users u ON u.id = p.received_by
            WHERE p.cancelled_at IS NULL AND p.method = 'cash'

            UNION ALL

            SELECT 
                CONCAT('out_', e.id) AS id,
                'out' AS type,
                CONCAT('DÉP-', e.id) AS reference,
                e.amount AS amount,
                CAST(CONCAT(e.spent_on, ' 12:00:00') AS DATETIME) AS occurred_at,
                e.description AS label,
                COALESCE(c.name, 'Dépense') AS party,
                NULL AS student_id,
                u.name AS operator_name
            FROM expenses e
            LEFT JOIN expense_categories c ON c.id = e.expense_category_id
            LEFT JOIN users u ON u.id = e.created_by
            WHERE e.status = 'approved';
        ");
    }

    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS cash_movements;");
    }
};
