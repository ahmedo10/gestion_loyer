<?php

namespace App\Actions\Billing;

use App\Actions\Access\SyncAccessRights;
use App\Exceptions\BillingRuleException;
use App\Models\ActivityLog;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Annule un paiement (erreur de saisie, chèque rejeté...) : le reçu reste visible, barré, et les factures sont réaffectées.
 */
class CancelPayment
{
    public function __construct(private AllocatePayments $allocatePayments) {}

    /**
     * @throws BillingRuleException
     */
    public function handle(Payment $payment, string $reason): void
    {
        if (trim($reason) === '') {
            throw new BillingRuleException('Indiquez le motif de l\'annulation.');
        }

        DB::transaction(function () use ($payment, $reason): void {
            $payment = Payment::query()->with('student')->lockForUpdate()->findOrFail($payment->getKey());
            if ($payment->isCancelled()) {
                throw new BillingRuleException('Ce paiement est déjà annulé.');
            }

            $payment->update([
                'cancelled_at' => now(),
                'cancelled_by' => auth()->id(),
                'cancel_reason' => $reason,
            ]);

            $this->allocatePayments->handle($payment->student);
            ActivityLog::record('payment.cancel', $payment, ['reason' => $reason]);
            DB::afterCommit(fn () => app(SyncAccessRights::class)->handle([$payment->student]));
        });
    }
}
