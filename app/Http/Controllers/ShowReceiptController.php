<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Setting;
use App\Models\Student;
use App\Support\FoyerProfile;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reçu imprimable (A5) : accessible au personnel autorisé et au résident concerné.
 */
class ShowReceiptController extends Controller
{
    public function __invoke(Request $request, Payment $payment): View
    {
        $staff = auth('web')->user();
        $student = auth('student')->user();

        abort_unless(
            ($staff !== null && $staff->can('view', $payment)) || ($student !== null && Student::spaceIsOpen() && $student->is($payment->student)),
            403,
        );

        $payment->load(['student', 'receiver', 'invoices' => fn ($query) => $query->orderBy('period')]);

        return view('receipts.show', [
            'payment' => $payment,
            'foyerName' => Setting::valueOf('foyer_name'),
            'logoUrl' => FoyerProfile::logoUrl(),
            'amountInWords' => Money::words($payment->amount),
            'balanceAfter' => $payment->student->balance(),
        ]);
    }
}
