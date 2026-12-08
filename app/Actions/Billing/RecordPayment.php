<?php

namespace App\Actions\Billing;

use App\Enums\PaymentMethod;
use App\Exceptions\BillingRuleException;
use App\Models\ActivityLog;
use App\Models\Payment;
use App\Models\Sequence;
use App\Models\Tenant;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Encaisse un paiement : numéro de reçu sans trou, puis affectation aux factures les plus anciennes.
 */
class RecordPayment
{
    public function __construct(private AllocatePayments $allocatePayments) {}

    /**
     * @throws BillingRuleException
     */
    public function handle(
        Tenant $tenant,
        float|string $amount,
        PaymentMethod $method,
        Carbon $paidAt,
        ?string $reference = null,
        ?string $notes = null,
    ): Payment {
        if (Money::toMillimes($amount) <= 0) {
            throw new BillingRuleException('Le montant doit être positif.');
        }
        if ($paidAt->isFuture()) {
            throw new BillingRuleException('La date du paiement ne peut pas être dans le futur.');
        }

        return DB::transaction(function () use ($tenant, $amount, $method, $paidAt, $reference, $notes): Payment {
            $year = $paidAt->format('Y');
            $currentSession = \App\Models\CashRegisterSession::currentOpenSession();

            $payment = Payment::create([
                'receipt_number' => sprintf('R%s-%05d', $year, Sequence::next("receipt-{$year}")),
                'tenant_id' => $tenant->getKey(),
                'amount' => Money::fromMillimes(Money::toMillimes($amount)),
                'method' => $method,
                'reference' => $reference,
                'paid_at' => $paidAt,
                'received_by' => auth()->id(),
                'cash_register_session_id' => ($method === PaymentMethod::Cash && $currentSession) ? $currentSession->id : null,
                'notes' => $notes,
            ]);

            $this->allocatePayments->handle($tenant);
            ActivityLog::record('payment.record', $payment, ['amount' => $payment->amount]);

            return $payment;
        });
    }
}
