<?php

use App\Documents\DocForgeRenderer;
use App\Documents\DocumentRenderer;
use App\Documents\DocumentRenderingFailed;
use App\Documents\DompdfRenderer;
use App\Documents\Paper;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const SAMPLE_HTML = '<!doctype html><html><body><h1>Orçamento</h1></body></html>';
const FAKE_PDF = "%PDF-1.7\nfake";

function docForge(bool $fallback = false): DocForgeRenderer
{
    return new DocForgeRenderer('https://forge.test', 'df_test_key', $fallback ? new DompdfRenderer : null, timeout: 5, retries: 2, retrySleepMs: 0);
}

it('uses dompdf by default', function () {
    expect(app(DocumentRenderer::class))->toBeInstanceOf(DompdfRenderer::class)
        ->and(substr(app(DocumentRenderer::class)->render(SAMPLE_HTML, Paper::A5), 0, 5))->toBe('%PDF-');
});

it('binds doc-forge when configured and refuses unknown drivers', function () {
    config(['documents.driver' => 'doc-forge', 'documents.doc_forge.key' => 'df_x']);
    expect(app(DocumentRenderer::class))->toBeInstanceOf(DocForgeRenderer::class);

    config(['documents.driver' => 'wkhtml']);
    app(DocumentRenderer::class);
})->throws(InvalidArgumentException::class);

function rendered(string $id = 'f1'): array
{
    return ['id' => $id, 'filename' => 'arquivo.pdf', 'contentType' => 'application/pdf', 'source' => 'render', 'pages' => 1];
}

it('renders through doc-forge and downloads the pdf through the api', function () {
    Http::fake([
        'forge.test/v1/renders' => Http::response(rendered('f-42'), 201),
        'forge.test/v1/files/f-42/content' => Http::response(FAKE_PDF, 200, ['Content-Type' => 'application/pdf']),
    ]);

    expect(docForge()->render(SAMPLE_HTML, Paper::A5))->toBe(FAKE_PDF);

    Http::assertSentInOrder([
        fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === 'https://forge.test/v1/renders'
            && $request->hasHeader('Authorization', 'Bearer df_test_key')
            && $request['html'] === SAMPLE_HTML
            && $request['options'] === ['format' => 'A5', 'printBackground' => true]
            && ! isset($request['paper']),
        fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === 'https://forge.test/v1/files/f-42/content'
            && $request->hasHeader('Authorization', 'Bearer df_test_key'),
    ]);
});

it('retries 5xx answers on the render', function () {
    Http::fake([
        'forge.test/v1/renders' => Http::sequence()
            ->push('busy', 503)
            ->push('restarting', 500)
            ->push(rendered(), 201),
        'forge.test/v1/files/*' => Http::response(FAKE_PDF, 200),
    ]);

    expect(docForge()->render(SAMPLE_HTML, Paper::A4))->toBe(FAKE_PDF);
    Http::assertSentCount(4);
});

it('retries 5xx answers on the download', function () {
    Http::fake([
        'forge.test/v1/renders' => Http::response(rendered(), 201),
        'forge.test/v1/files/*' => Http::sequence()
            ->push('storage down', 503)
            ->push(FAKE_PDF, 200),
    ]);

    expect(docForge()->render(SAMPLE_HTML, Paper::A4))->toBe(FAKE_PDF);
    Http::assertSentCount(3);
});

it('fails with a 503 after the retries when there is no fallback', function () {
    Http::fake(['forge.test/v1/renders' => Http::response('down', 502)]);

    try {
        docForge()->render(SAMPLE_HTML, Paper::A4);
        $this->fail('expected a failure');
    } catch (DocumentRenderingFailed $failure) {
        expect($failure->getStatusCode())->toBe(503);
    }

    Http::assertSentCount(3);
});

it('does not retry a refused document and shows the problem detail', function () {
    Http::fake(['forge.test/v1/renders' => Http::response(
        ['status' => 413, 'code' => 'payload_too_large', 'detail' => 'HTML acima de 2 MB'],
        413,
        ['Content-Type' => 'application/problem+json'],
    )]);

    expect(fn () => docForge()->render(SAMPLE_HTML, Paper::A4))
        ->toThrow(DocumentRenderingFailed::class, 'HTML acima de 2 MB');
    Http::assertSentCount(1);
});

it('refuses a download that is not a pdf', function () {
    Http::fake([
        'forge.test/v1/renders' => Http::response(rendered(), 201),
        'forge.test/v1/files/*' => Http::response('<html>login</html>', 200),
    ]);

    docForge()->render(SAMPLE_HTML, Paper::A4);
})->throws(DocumentRenderingFailed::class, 'não devolveu um PDF');

it('refuses a render answer without the file id', function () {
    Http::fake(['forge.test/v1/renders' => Http::response(['status' => 'ok'], 201)]);

    expect(fn () => docForge()->render(SAMPLE_HTML, Paper::A4))
        ->toThrow(DocumentRenderingFailed::class, 'não informou o arquivo');
    Http::assertSentCount(1);
});

it('fails when doc-forge is not configured', function () {
    Http::fake();

    expect(fn () => (new DocForgeRenderer('https://forge.test', null))->render(SAMPLE_HTML, Paper::A4))
        ->toThrow(DocumentRenderingFailed::class);
    Http::assertNothingSent();
});

it('prints with dompdf when doc-forge fails and fallback is on', function () {
    Log::spy();
    Http::fake(['forge.test/v1/renders' => Http::failedConnection()]);

    $pdf = docForge(fallback: true)->render(SAMPLE_HTML, Paper::A4);

    expect(substr($pdf, 0, 5))->toBe('%PDF-')->and($pdf)->not->toBe(FAKE_PDF);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'rendering locally'));
});

it('stops retrying when the time budget runs out and falls back', function () {
    $clock = 0;
    // Each answer takes 7 s: with a 12 s budget only two attempts fit, not the three allowed.
    Http::fake(function () use (&$clock) {
        $clock += 7_000;

        return Http::response('busy', 503);
    });

    $renderer = new DocForgeRenderer('https://forge.test', 'df_test_key', new DompdfRenderer, timeout: 10, retries: 2, retrySleepMs: 0, budgetMs: 12_000, clock: function () use (&$clock): int {
        return $clock;
    });

    expect(substr($renderer->render(SAMPLE_HTML, Paper::A4), 0, 5))->toBe('%PDF-');
    Http::assertSentCount(2);
});

it('does not start another attempt with less than a second left', function () {
    $clock = 0;
    Http::fake(function () use (&$clock) {
        $clock += 11_500;

        return Http::response('busy', 503);
    });

    $renderer = new DocForgeRenderer('https://forge.test', 'df_test_key', timeout: 10, retries: 2, retrySleepMs: 0, budgetMs: 12_000, clock: function () use (&$clock): int {
        return $clock;
    });

    expect(fn () => $renderer->render(SAMPLE_HTML, Paper::A4))->toThrow(DocumentRenderingFailed::class, '503');
    Http::assertSentCount(1);
});
