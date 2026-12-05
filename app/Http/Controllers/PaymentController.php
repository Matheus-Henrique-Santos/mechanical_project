<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Payments\CashDay;
use App\Payments\ReceiptPdf;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PaymentController extends Controller
{
    /** The day's cash: ?dia=2026-12-05, today when missing or not a real date. */
    public function cash(Request $request): View
    {
        $today = CarbonImmutable::today();
        $day = $today;
        $input = $request->query('dia');

        if (is_string($input) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $input) === 1) {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $input);

            if ($parsed instanceof CarbonImmutable && $parsed->format('Y-m-d') === $input && $parsed->lte($today)) {
                $day = $parsed;
            }
        }

        return view('payments.cash', ['cash' => CashDay::of($day), 'today' => $today]);
    }

    /**
     * Bound through the workshop scope: another workshop's payment is a 404. Refunds
     * have no receipt of their own.
     */
    public function receipt(Payment $payment, ReceiptPdf $pdf): Response
    {
        abort_if($payment->isRefund(), 404);

        return response($pdf->render($payment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$pdf->filename($payment).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
