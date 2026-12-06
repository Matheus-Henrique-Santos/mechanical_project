<?php

return [

    /*
    | Who turns the printable documents (quote, receipt) into PDF: "dompdf" (inside
    | this application, the default) or "doc-forge" (the documents service, which
    | renders with a real browser engine). See App\Documents\DocumentRenderer.
    */
    'driver' => env('DOCUMENTS_DRIVER', 'dompdf'),

    // When doc-forge fails (down, slow, refuses the request), print with dompdf instead of failing the download.
    'fallback' => (bool) env('DOCUMENTS_FALLBACK', true),

    'doc_forge' => [
        'url' => rtrim((string) env('DOC_FORGE_URL', 'http://localhost:8080'), '/'),
        'key' => env('DOC_FORGE_KEY'),
        'timeout' => (int) env('DOC_FORGE_TIMEOUT', 10),
        // Extra attempts on connection errors and 5xx answers.
        'retries' => (int) env('DOC_FORGE_RETRIES', 2),
        'retry_sleep_ms' => 200,
        // Seconds the whole render may take, attempts included, before giving up (or falling back).
        'budget' => (int) env('DOC_FORGE_BUDGET', 12),
    ],

];
