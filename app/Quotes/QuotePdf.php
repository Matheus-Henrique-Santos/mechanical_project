<?php

namespace App\Quotes;

use App\Models\Quote;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Renders a quote as an A4 PDF from a Blade view. Remote resources are off: the
 * document only uses what is inside the HTML, so a customer name can never make
 * the server fetch a URL.
 */
final class QuotePdf
{
    public function render(Quote $quote): string
    {
        $quote->loadMissing(['items', 'customer', 'vehicle', 'workshop']);

        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setTempDir(sys_get_temp_dir());

        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('quotes.pdf', ['quote' => $quote, 'totals' => $quote->totals()])->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();

        return (string) $pdf->output();
    }

    public function filename(Quote $quote): string
    {
        return "orcamento-{$quote->formattedNumber()}.pdf";
    }
}
