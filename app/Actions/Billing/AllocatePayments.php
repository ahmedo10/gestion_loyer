<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Student;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Répartit les paiements valides d'un résident sur ses factures, de la plus ancienne à la plus récente.
 * Recalcul complet et déterministe : appelé après chaque encaissement, annulation ou nouvelle facture.
 * Le reliquat non affecté constitue une avance, consommée par les factures suivantes.
 */
class AllocatePayments
{
    public function handle(Student $student): void
    {
        DB::transaction(function () use ($student): void {
            Student::query()->whereKey($student->getKey())->lockForUpdate()->first();

            $invoices = Invoice::query()
                ->whereBelongsTo($student)
                ->where('status', '!=', InvoiceStatus::Cancelled)
                ->orderBy('due_date')->orderBy('period')->orderBy('id')
                ->get();

            $payments = Payment::query()
                ->whereBelongsTo($student)
                ->orderBy('paid_at')->orderBy('id')
                ->get();

            PaymentAllocation::query()->whereIn('payment_id', $payments->modelKeys())->delete();

            $remaining = $payments->reject->isCancelled()
                ->map(fn (Payment $payment): array => ['id' => $payment->id, 'millimes' => Money::toMillimes($payment->amount)])
                ->values()
                ->all();

            $allocations = [];
            $cursor = 0;

            foreach ($invoices as $invoice) {
                $due = Money::toMillimes($invoice->amount);
                $paid = 0;

                while ($paid < $due && $cursor < count($remaining)) {
                    $take = min($due - $paid, $remaining[$cursor]['millimes']);
                    $allocations[] = [
                        'payment_id' => $remaining[$cursor]['id'],
                        'invoice_id' => $invoice->id,
                        'amount' => Money::fromMillimes($take),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    $paid += $take;
                    $remaining[$cursor]['millimes'] -= $take;
                    if ($remaining[$cursor]['millimes'] === 0) {
                        $cursor++;
                    }
                }

                $invoice->update([
                    'paid_amount' => Money::fromMillimes($paid),
                    'status' => match (true) {
                        $paid >= $due => InvoiceStatus::Paid,
                        $paid > 0 => InvoiceStatus::Partial,
                        default => InvoiceStatus::Unpaid,
                    },
                ]);
            }

            if ($allocations !== []) {
                PaymentAllocation::query()->insert($allocations);
            }
        });
    }
}
