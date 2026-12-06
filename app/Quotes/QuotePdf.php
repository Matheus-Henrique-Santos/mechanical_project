<?php

namespace App\Quotes;

use App\Documents\DocumentRenderer;
use App\Documents\Paper;
use App\Models\Quote;

/**
 * Renders a quote as an A4 PDF from a Blade view, through whichever
 * DocumentRenderer is configured. The document only uses what is inside the
 * HTML, so a customer name can never make a server fetch a URL.
 */
final readonly class QuotePdf
{
    public function __construct(private DocumentRenderer $renderer) {}

    public function render(Quote $quote): string
    {
        return $this->renderer->render($this->html($quote), Paper::A4);
    }

    /**
     * The document as HTML. Once the customer answered, it carries the answer line by
     * line and the approved total, so the printed copy matches what was agreed.
     */
    public function html(Quote $quote): string
    {
        $quote->loadMissing(['items', 'customer', 'vehicle', 'workshop']);

        return view('quotes.pdf', [
            'quote' => $quote,
            'totals' => $quote->totals(),
            'approved' => $quote->isAnswered() ? $quote->approvedTotals() : null,
        ])->render();
    }

    public function filename(Quote $quote): string
    {
        return "orcamento-{$quote->formattedNumber()}.pdf";
    }
}
