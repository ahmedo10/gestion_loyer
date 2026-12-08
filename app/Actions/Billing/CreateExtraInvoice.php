<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceLineType;
use App\Exceptions\BillingRuleException;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Student;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Facture spécifique, hors loyer mensuel : frais de dossier, dégâts, nuits supplémentaires…
 * Elle n'est rattachée à aucun séjour et se règle comme les autres factures du résident.
 */
class CreateExtraInvoice
{
    public function __construct(private RecalculateInvoice $recalculateInvoice) {}

    /**
     * @param  list<array{type: InvoiceLineType|string, label: string, amount: float|string}>  $lines
     *
     * @throws BillingRuleException
     */
    public function handle(Student $student, string $label, Carbon $period, Carbon $dueDate, array $lines, ?string $notes = null): Invoice
    {
        if (blank(trim($label))) {
            throw new BillingRuleException('Indiquez l\'intitulé de la facture.');
        }
        if ($lines === []) {
            throw new BillingRuleException('Ajoutez au moins une ligne.');
        }

        $total = 0;
        foreach ($lines as $index => $line) {
            $type = $line['type'] instanceof InvoiceLineType ? $line['type'] : InvoiceLineType::from($line['type']);
            $millimes = Money::toMillimes($line['amount']);
            if ($type === InvoiceLineType::Rent || $millimes <= 0 || blank(trim($line['label']))) {
                throw new BillingRuleException('Chaque ligne doit être un frais ou une remise, avec un libellé et un montant positif.');
            }
            $lines[$index] = ['type' => $type, 'label' => trim($line['label']), 'millimes' => $type === InvoiceLineType::Discount ? -$millimes : $millimes];
            $total += $lines[$index]['millimes'];
        }
        if ($total <= 0) {
            throw new BillingRuleException('Le total de la facture doit être positif.');
        }

        return DB::transaction(function () use ($student, $label, $period, $dueDate, $lines, $notes): Invoice {
            $invoice = Invoice::query()->create([
                'student_id' => $student->id,
                'stay_id' => null,
                'kind' => InvoiceKind::Extra,
                'period' => $period->format('Y-m'),
                'label' => trim($label),
                'amount' => 0,
                'due_date' => $dueDate,
                'notes' => $notes,
            ]);

            foreach ($lines as $line) {
                $invoice->lines()->create([
                    'type' => $line['type'],
                    'label' => $line['label'],
                    'amount' => Money::fromMillimes($line['millimes']),
                    'created_by' => auth()->id(),
                ]);
            }

            $this->recalculateInvoice->handle($invoice->load('student'));
            ActivityLog::record('invoice.create', $invoice, ['label' => $invoice->label, 'amount' => $invoice->fresh()->amount]);

            return $invoice->fresh();
        });
    }
}
