<?php

namespace App\Http\Controllers;

use App\Actions\Billing\BuildCashReport;
use App\Enums\Role;
use App\Models\CashRegisterSession;
use App\Support\BusinessProfile;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Arrêté de caisse (une session) ou journal de caisse (une période), imprimable en A4.
 * Réservé au gérant et au comptable, comme l'écran Journal de caisse.
 */
class ShowCashReportController extends Controller
{
    public function __invoke(Request $request, BuildCashReport $buildCashReport): View
    {
        abort_unless(auth('web')->user()?->hasRole(Role::Manager, Role::Accountant), 403);

        $validated = $request->validate([
            'session' => ['nullable', 'integer', 'exists:cash_register_sessions,id'],
            'du' => ['required_without:session', 'nullable', 'date_format:Y-m-d'],
            'au' => ['required_without:session', 'nullable', 'date_format:Y-m-d', 'after_or_equal:du'],
        ]);

        $report = isset($validated['session'])
            ? $buildCashReport->forSession(CashRegisterSession::query()->with(['openedByUser', 'closedByUser'])->findOrFail($validated['session']))
            : $buildCashReport->forPeriod(Carbon::parse($validated['du']), Carbon::parse($validated['au']));

        $finalAmount = $report['session']?->closing_amount ?? $report['expected'] ?? $report['net'];

        return view('reports.cash', [
            'report' => $report,
            'businessName' => BusinessProfile::name(),
            'legalName' => BusinessProfile::legalName(),
            'address' => BusinessProfile::fullAddress(),
            'taxId' => BusinessProfile::value('business_tax_id'),
            'tradeRegister' => BusinessProfile::value('business_trade_register'),
            'phone' => BusinessProfile::value('business_phone'),
            'logoUrl' => BusinessProfile::logoUrl(),
            'finalAmountInWords' => (float) $finalAmount >= 0 ? Money::words($finalAmount) : 'Moins '.lcfirst(Money::words(-(float) $finalAmount)),
            'printedBy' => auth('web')->user()->name,
        ]);
    }
}
