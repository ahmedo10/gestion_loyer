<?php

namespace App\Actions\Billing;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentMethod;
use App\Models\CashRegisterSession;
use App\Models\Expense;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Journal de caisse d'une session ou d'une période : recettes en espèces (reçus non annulés)
 * et dépenses validées, dans l'ordre chronologique avec solde cumulé.
 *
 * Les totaux servent aussi à l'ouverture et à la clôture de caisse : l'écran et l'arrêté imprimé
 * affichent ainsi toujours les mêmes chiffres.
 */
class BuildCashReport
{
    /**
     * @return array{
     *     from: Carbon,
     *     until: Carbon,
     *     session: ?CashRegisterSession,
     *     opening: ?string,
     *     movements: Collection<int, array{date: Carbon, with_time: bool, reference: string, label: string, party: string, in: ?string, out: ?string, balance: string}>,
     *     cash_in: string,
     *     cash_out: string,
     *     net: string,
     *     expected: ?string,
     *     receipts_count: int,
     *     expenses_by_category: Collection<string, string>,
     *     cancelled: Collection<int, Payment>,
     *     sessions: Collection<int, CashRegisterSession>
     * }
     */
    public function forSession(CashRegisterSession $session): array
    {
        $until = $session->closed_at ?? now();

        return $this->build($session->opened_at, $until, $session);
    }

    /**
     * Même structure que forSession(), sans fond de caisse ni solde théorique mais avec les sessions de la période.
     *
     * @return array<string, mixed>
     */
    public function forPeriod(Carbon $from, Carbon $until): array
    {
        return $this->build($from->copy()->startOfDay(), $until->copy()->endOfDay(), null);
    }

    /**
     * Totaux seuls, pour l'écran de caisse.
     *
     * @return array{cash_in: float, cash_out: float, expected: float}
     */
    public function totals(CashRegisterSession $session): array
    {
        $until = $session->closed_at ?? now();
        $inMillimes = Money::toMillimes((string) $this->receipts($session->opened_at, $until)->sum('amount'));
        $outMillimes = Money::toMillimes((string) $this->expenses($session->opened_at, $until)->sum('amount'));

        return [
            'cash_in' => $inMillimes / 1000.0,
            'cash_out' => $outMillimes / 1000.0,
            'expected' => (Money::toMillimes($session->opening_amount) + $inMillimes - $outMillimes) / 1000.0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function build(Carbon $from, Carbon $until, ?CashRegisterSession $session): array
    {
        $receipts = $this->receipts($from, $until)->with('tenant')->orderBy('paid_at')->get();
        $expenses = $this->expenses($from, $until)->with(['category', 'property'])->orderBy('spent_on')->orderBy('id')->get();

        $entries = $receipts->map(fn (Payment $payment): array => [
            'date' => $payment->paid_at,
            'with_time' => true,
            'reference' => $payment->receipt_number,
            'label' => $payment->reference ?: 'Encaissement loyer',
            'party' => $payment->tenant?->full_name ?? '—',
            'in' => Money::toMillimes($payment->amount),
            'out' => null,
        ])->concat($expenses->map(fn (Expense $expense): array => [
            'date' => $expense->spent_on,
            'with_time' => false,
            'reference' => 'DÉP-'.$expense->id,
            'label' => ($expense->description ?: ($expense->category?->name ?? 'Dépense')).($expense->property ? ' · '.$expense->property->reference : ''),
            'party' => $expense->supplier ?: ($expense->category?->name ?? '—'),
            'in' => null,
            'out' => Money::toMillimes($expense->amount),
            // Une dépense n'a qu'une date : on la classe à l'heure de sa saisie dans la journée
            'sort' => $expense->spent_on->format('Y-m-d').' '.($expense->created_at?->format('H:i:s') ?? '23:59:59'),
        ]))->sortBy(fn (array $entry): string => $entry['sort'] ?? $entry['date']->format('Y-m-d H:i:s'))->values();

        $openingMillimes = $session !== null ? Money::toMillimes($session->opening_amount) : 0;
        $running = $openingMillimes;
        $movements = $entries->map(function (array $entry) use (&$running): array {
            $running += ($entry['in'] ?? 0) - ($entry['out'] ?? 0);

            return [
                ...$entry,
                'in' => $entry['in'] !== null ? Money::fromMillimes($entry['in']) : null,
                'out' => $entry['out'] !== null ? Money::fromMillimes($entry['out']) : null,
                'balance' => Money::fromMillimes($running),
            ];
        });

        $inMillimes = (int) $entries->sum('in');
        $outMillimes = (int) $entries->sum('out');

        return [
            'from' => $from,
            'until' => $until,
            'session' => $session,
            'opening' => $session !== null ? Money::fromMillimes($openingMillimes) : null,
            'movements' => $movements,
            'cash_in' => Money::fromMillimes($inMillimes),
            'cash_out' => Money::fromMillimes($outMillimes),
            'net' => Money::fromMillimes($inMillimes - $outMillimes),
            'expected' => $session !== null ? Money::fromMillimes($openingMillimes + $inMillimes - $outMillimes) : null,
            'receipts_count' => $receipts->count(),
            'expenses_by_category' => $expenses
                ->groupBy(fn (Expense $expense): string => $expense->category?->name ?? 'Sans catégorie')
                ->map(fn (Collection $group): string => Money::fromMillimes($group->sum(fn (Expense $expense): int => Money::toMillimes($expense->amount))))
                ->sortKeys(),
            'cancelled' => Payment::query()
                ->with('tenant')
                ->where('method', PaymentMethod::Cash)
                ->whereNotNull('cancelled_at')
                ->whereBetween('paid_at', [$from, $until])
                ->orderBy('paid_at')
                ->get(),
            'sessions' => $session !== null ? collect() : CashRegisterSession::query()
                ->with(['openedByUser', 'closedByUser'])
                ->whereBetween('opened_at', [$from, $until])
                ->orderBy('opened_at')
                ->get(),
        ];
    }

    /**
     * @return Builder<Payment>
     */
    private function receipts(Carbon $from, Carbon $until): Builder
    {
        return Payment::query()
            ->whereNull('cancelled_at')
            ->where('method', PaymentMethod::Cash)
            ->whereBetween('paid_at', [$from, $until]);
    }

    /**
     * @return Builder<Expense>
     */
    private function expenses(Carbon $from, Carbon $until): Builder
    {
        return Expense::query()
            ->where('status', ExpenseStatus::Approved)
            ->whereBetween('spent_on', [$from->toDateString(), $until->toDateString()]);
    }
}
