<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Setting;
use App\Support\BusinessProfile;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reçu imprimable (A5), réservé au personnel autorisé.
 */
class ShowReceiptController extends Controller
{
    public function __invoke(Request $request, Payment $payment): View
    {
        abort_unless(auth('web')->user()?->can('view', $payment), 403);

        $payment->load(['tenant', 'receiver', 'invoices' => fn ($query) => $query->orderBy('period')]);

        return view('receipts.show', [
            'payment' => $payment,
            'businessName' => Setting::valueOf('business_name'),
            'logoUrl' => BusinessProfile::logoUrl(),
            'amountInWords' => Money::words($payment->amount),
            'balanceAfter' => $payment->tenant->balance(),
        ]);
    }
}
