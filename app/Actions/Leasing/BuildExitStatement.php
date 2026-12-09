<?php

namespace App\Actions\Leasing;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * Bilan de sortie d'une location : factures non annulées, paiements (reçus non annulés) affectés à ces factures,
 * et solde final après la caution. Une location encore en cours donne un bilan provisoire à date.
 *
 * Un reçu peut régler des factures de plusieurs locations du même locataire : seule la part affectée
 * à cette location est comptée (« allocated »), le montant total du reçu est donné pour information.
 */
class BuildExitStatement
{
    /**
     * @return array{
     *     lease: Lease,
     *     is_final: bool,
     *     invoices: Collection<int, Invoice>,
     *     payments: Collection<int, array{payment: Payment, allocated: string}>,
     *     invoiced: string,
     *     paid: string,
     *     balance: string,
     *     overdue_count: int,
     *     deposit: string,
     *     deposit_returned: ?string,
     *     deposit_retained: ?string,
     *     settlement: ?string
     * }
     */
    public function handle(Lease $lease): array
    {
        $lease->loadMissing(['tenant', 'property.building', 'latestContract']);

        $invoices = $lease->invoices()
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->orderBy('period')
            ->orderBy('id')
            ->get();

        $payments = Payment::query()
            ->whereNull('cancelled_at')
            ->whereHas('invoices', fn ($query) => $query->where('invoices.lease_id', $lease->id))
            ->with(['receiver', 'invoices' => fn ($query) => $query->where('invoices.lease_id', $lease->id)])
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get()
            ->map(fn (Payment $payment): array => [
                'payment' => $payment,
                'allocated' => Money::fromMillimes((int) $payment->invoices->sum(fn (Invoice $invoice): int => Money::toMillimes($invoice->pivot->amount))),
            ]);

        $invoicedMillimes = (int) $invoices->sum(fn (Invoice $invoice): int => Money::toMillimes($invoice->amount));
        $paidMillimes = (int) $invoices->sum(fn (Invoice $invoice): int => Money::toMillimes($invoice->paid_amount));
        $balanceMillimes = $invoicedMillimes - $paidMillimes;

        $depositMillimes = Money::toMillimes($lease->deposit);
        $returnedMillimes = $lease->deposit_returned !== null ? Money::toMillimes($lease->deposit_returned) : null;
        $retainedMillimes = $returnedMillimes !== null ? $depositMillimes - $returnedMillimes : null;

        return [
            'lease' => $lease,
            'is_final' => $lease->end_date !== null,
            'invoices' => $invoices,
            'payments' => $payments,
            'invoiced' => Money::fromMillimes($invoicedMillimes),
            'paid' => Money::fromMillimes($paidMillimes),
            'balance' => Money::fromMillimes($balanceMillimes),
            'overdue_count' => $invoices->filter(fn (Invoice $invoice): bool => $invoice->isOverdue())->count(),
            'deposit' => Money::fromMillimes($depositMillimes),
            'deposit_returned' => $returnedMillimes !== null ? Money::fromMillimes($returnedMillimes) : null,
            'deposit_retained' => $retainedMillimes !== null ? Money::fromMillimes($retainedMillimes) : null,
            // Reste dû après imputation de la caution retenue (négatif : somme à rendre au locataire)
            'settlement' => $retainedMillimes !== null ? Money::fromMillimes($balanceMillimes - $retainedMillimes) : null,
        ];
    }
}
