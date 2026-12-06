<?php

namespace App\Documents;

use Dompdf\Dompdf;
use Dompdf\Options;

/** Renders inside the application with dompdf. Remote resources and PHP are off. */
final class DompdfRenderer implements DocumentRenderer
{
    public function render(string $html, Paper $paper): string
    {
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setTempDir(sys_get_temp_dir());

        $pdf = new Dompdf($options);
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper($paper->value);
        $pdf->render();

        return (string) $pdf->output();
    }
}
