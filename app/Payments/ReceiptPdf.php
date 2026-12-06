<?php

namespace App\Payments;

use App\Documents\DocumentRenderer;
use App\Documents\Paper;
use App\Models\Payment;

/**
 * Renders the receipt of one payment as an A5 PDF through the configured
 * DocumentRenderer. Like the quote PDF, the HTML is self-contained.
 */
final readonly class ReceiptPdf
{
    public function __construct(private Cashier $cashier, private DocumentRenderer $renderer) {}

    public function render(Payment $payment): string
    {
        $payment->loadMissing(['serviceOrder.customer', 'serviceOrder.vehicle', 'serviceOrder.items', 'workshop', 'receiver', 'refunds']);

        return $this->renderer->render(view('payments.receipt', [
            'payment' => $payment,
            'order' => $payment->serviceOrder,
            'balance' => $this->cashier->balanceOf($payment->serviceOrder),
        ])->render(), Paper::A5);
    }

    public function filename(Payment $payment): string
    {
        return 'recibo-'.strtolower($payment->receiptNumber()).'.pdf';
    }
}
