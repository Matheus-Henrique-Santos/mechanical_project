<?php

namespace App\Documents;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Renders through the doc-forge service (HTML → PDF with a headless browser).
 *
 * Contract used (doc-forge v1, bearer API key "df_…"):
 * - POST /v1/renders  {html, paper: {format}, options: {print_background: true}}
 *   with "Accept: application/pdf" → 200 PDF bytes (synchronous render)
 *   | 4xx {error: {code, message}} | 5xx.
 * Rendering is pure (same HTML, same PDF), so connection errors and 5xx are
 * retried. A 4xx, a body that is not a PDF or a failure after the retries ends in
 * DocumentRenderingFailed — or, when fallback is on, in the dompdf copy, so the
 * download never depends on the service being up.
 */
final readonly class DocForgeRenderer implements DocumentRenderer
{
    public function __construct(
        private string $url,
        private ?string $key,
        private ?DocumentRenderer $fallback = null,
        private int $timeout = 10,
        private int $retries = 2,
        private int $retrySleepMs = 200,
    ) {}

    public function render(string $html, Paper $paper): string
    {
        try {
            return $this->remote($html, $paper);
        } catch (DocumentRenderingFailed $failure) {
            if ($this->fallback === null) {
                throw $failure;
            }

            Log::warning('doc-forge: rendering locally after a failure', ['error' => $failure->getMessage()]);

            return $this->fallback->render($html, $paper);
        }
    }

    private function remote(string $html, Paper $paper): string
    {
        if ($this->url === '' || $this->key === null || $this->key === '') {
            throw DocumentRenderingFailed::because('doc-forge sem DOC_FORGE_URL/DOC_FORGE_KEY');
        }

        try {
            $response = Http::baseUrl($this->url)
                ->withToken($this->key)
                ->accept('application/pdf')
                ->asJson()
                ->timeout($this->timeout)
                ->retry(
                    $this->retries + 1,
                    $this->retrySleepMs,
                    fn (Throwable $exception): bool => $exception instanceof ConnectionException
                        || ($exception instanceof RequestException && $exception->response->serverError()),
                    throw: false,
                )
                ->post('/v1/renders', [
                    'html' => $html,
                    'paper' => ['format' => $paper->value],
                    'options' => ['print_background' => true],
                ]);
        } catch (ConnectionException $exception) {
            throw DocumentRenderingFailed::because('doc-forge fora do ar', $exception);
        }

        return $this->pdfFrom($response);
    }

    private function pdfFrom(Response $response): string
    {
        if (! $response->successful()) {
            Log::warning('doc-forge: unexpected answer', ['status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);

            throw DocumentRenderingFailed::because($response->serverError()
                ? "doc-forge respondeu {$response->status()}"
                : 'doc-forge recusou o documento: '.(string) ($response->json('error.message') ?? $response->status()));
        }

        $body = $response->body();

        if (! str_starts_with($body, '%PDF-')) {
            throw DocumentRenderingFailed::because('doc-forge não devolveu um PDF');
        }

        return $body;
    }
}
