<?php

namespace App\Payments;

use App\Models\Payment;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Renders the receipt of one payment as an A5 PDF. Like the quote PDF, remote
 * resources are off: nothing the customer typed can make the server fetch a URL.
 */
final class ReceiptPdf
{
    public function __construct(private readonly Cashier $cashier) {}

    public function render(Payment $payment): string
    {
        $payment->loadMissing(['serviceOrder.customer', 'serviceOrder.vehicle', 'serviceOrder.items', 'workshop', 'receiver', 'refunds']);

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setTempDir(sys_get_temp_dir());

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('payments.receipt', [
            'payment' => $payment,
            'order' => $payment->serviceOrder,
            'balance' => $this->cashier->balanceOf($payment->serviceOrder),
        ])->render(), 'UTF-8');
        $pdf->setPaper('A5');
        $pdf->render();

        return (string) $pdf->output();
    }

    public function filename(Payment $payment): string
    {
        return 'recibo-'.strtolower($payment->receiptNumber()).'.pdf';
    }
}
