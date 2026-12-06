<?php

namespace App\Documents;

/**
 * Turns a self-contained HTML document into PDF bytes. The HTML must not depend on
 * remote resources: every driver renders with network access off, so nothing a
 * customer typed can make a server fetch a URL.
 *
 * Drivers (config/documents.php): dompdf (default, in-process) and doc-forge.
 */
interface DocumentRenderer
{
    /**
     * @return string the PDF, starting with "%PDF-"
     *
     * @throws DocumentRenderingFailed
     */
    public function render(string $html, Paper $paper): string;
}
