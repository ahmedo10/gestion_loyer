<?php

namespace App\Filament\Widgets;

use App\Enums\InvoiceStatus;
use App\Filament\Pages\UnpaidAlerts;
use App\Filament\Resources\Expenses\ExpenseResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Chiffres clés des finances du mois.
 */
class FinanceOverview extends StatsOverviewWidget
{
    protected static ?int $sort = 0;

    protected ?string $pollingInterval = null;

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Invoice::class);
    }

    protected function getStats(): array
    {
        $period = now()->format('Y-m');

        $collected = Payment::query()->valid()
            ->whereBetween('paid_at', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('amount');

        $billed = Invoice::query()
            ->where('period', $period)
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->sum('amount');

        $overdue = Invoice::query()->overdue()->toBase()
            ->selectRaw('COUNT(*) AS invoices, COUNT(DISTINCT tenant_id) AS tenants, COALESCE(SUM(amount - paid_amount), 0) AS remaining')
            ->first();

        $rate = (float) $billed > 0 ? (int) round(Invoice::query()->where('period', $period)->where('status', '!=', InvoiceStatus::Cancelled)->sum('paid_amount') * 100 / $billed) : null;

        return [
            Stat::make('Encaissé ce mois', Money::format($collected))
                ->extraAttributes(['class' => 'lc-stat lc-stat-emerald'])
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->url(PaymentResource::getUrl()),
            Stat::make('Loyers du mois', Money::format($billed))
                ->extraAttributes(['class' => 'lc-stat lc-stat-indigo'])
                ->description($rate === null ? 'Factures du mois pas encore générées' : "{$rate} % déjà réglés")
                ->icon('heroicon-o-document-text')
                ->color($rate === null ? 'warning' : 'primary')
                ->url(InvoiceResource::getUrl()),
            Stat::make('Impayés en retard', Money::format($overdue->remaining))
                ->extraAttributes(['class' => 'lc-stat lc-stat-rose'])
                ->description("{$overdue->invoices} facture(s), {$overdue->tenants} locataire(s)")
                ->icon('heroicon-o-bell-alert')
                ->color((int) $overdue->invoices > 0 ? 'danger' : 'gray')
                ->url(UnpaidAlerts::getUrl()),
            ...$this->expenseStats(),
        ];
    }

    /**
     * Dépenses validées du mois, visibles du gérant et du comptable uniquement.
     *
     * @return array<int, Stat>
     */
    private function expenseStats(): array
    {
        if (! auth()->user()->can('viewAny', Expense::class)) {
            return [];
        }

        $spent = Expense::query()->approved()->spentThisMonth()->sum('amount');
        $pending = Expense::query()->pending()->count();

        return [
            Stat::make('Dépenses du mois', Money::format($spent))
                ->extraAttributes(['class' => 'lc-stat lc-stat-amber'])
                ->description($pending > 0 ? "{$pending} dépense(s) à valider" : 'Aucune dépense en attente')
                ->icon('heroicon-o-receipt-percent')
                ->color($pending > 0 ? 'warning' : 'gray')
                ->url(ExpenseResource::getUrl(parameters: ['activeTab' => $pending > 0 ? 'pending' : 'approved'])),
        ];
    }
}
