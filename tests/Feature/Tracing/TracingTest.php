<?php

use App\Jobs\SendNotificaMessage;
use App\Support\Tracing\TraceContext;
use App\Support\Tracing\Tracing;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

const CALLER_TRACE = '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01';

beforeEach(fn () => Context::flush());

it('continues the trace a caller sends and starts one when it is missing or invalid', function (?string $header, bool $sameTrace) {
    Route::get('/_trace-probe', fn () => response()->json(Context::all()));

    $response = $this->withHeaders(array_filter(['traceparent' => $header]))->get('/_trace-probe')->assertOk();

    expect($response->json('trace_id'))->toMatch('/^[0-9a-f]{32}$/')
        ->and($response->json('span_id'))->toMatch('/^[0-9a-f]{16}$/')
        ->and($response->json('span_id'))->not->toBe('00f067aa0ba902b7')
        ->and($response->json('trace_id') === '4bf92f3577b34da6a3ce929d0e0e4736')->toBe($sameTrace)
        ->and($response->json())->not->toHaveKey('traceparent'); // hidden: travels with jobs, not in logs
})->with([
    'valid' => [CALLER_TRACE, true],
    'invalid' => ['00-4BF92F3577B34DA6A3CE929D0E0E4736-00f067aa0ba902b7-01', false],
    'missing' => [null, false],
]);

it('writes trace_id and span_id on JSON log lines, as in Docker', function () {
    $file = tempnam(sys_get_temp_dir(), 'log');
    config(['logging.channels.json_probe' => [
        'driver' => 'monolog',
        'handler' => StreamHandler::class,
        'handler_with' => ['stream' => $file],
        'formatter' => JsonFormatter::class,
    ]]);
    $span = Tracing::begin(CALLER_TRACE);

    Log::channel('json_probe')->info('probe');

    $line = json_decode(trim((string) file_get_contents($file)), true);
    unlink($file);
    expect($line['message'])->toBe('probe')
        ->and($line['extra']['trace_id'] ?? null)->toBe('4bf92f3577b34da6a3ce929d0e0e4736')
        ->and($line['extra']['span_id'] ?? null)->toBe($span->spanId)
        ->and(json_encode($line))->not->toContain('traceparent');
});

it('starts a trace for each command run, but not for long-running workers', function () {
    $start = fn (string $command) => event(new CommandStarting($command, new ArrayInput([]), new NullOutput));

    $start('reminders:send');
    $first = Context::get('trace_id');
    Context::flush();
    $start('reminders:send');

    expect($first)->toMatch('/^[0-9a-f]{32}$/')
        ->and(Context::get('trace_id'))->toMatch('/^[0-9a-f]{32}$/')
        ->and(Context::get('trace_id'))->not->toBe($first);

    foreach (['queue:work', 'queue:listen', 'schedule:work', 'schedule:run', 'horizon', 'serve'] as $worker) {
        Context::flush();
        $start($worker);
        expect(Context::has('trace_id'))->toBeFalse("{$worker} should not hold one trace for every job");
    }
});

it('keeps the current trace when a command runs inside a request or job', function () {
    $outer = Tracing::begin(CALLER_TRACE);

    event(new CommandStarting('cache:clear', new ArrayInput([]), new NullOutput));

    expect(Context::get('trace_id'))->toBe($outer->traceId)
        ->and(Context::get('span_id'))->toBe($outer->spanId);
});

it('sends the job span to notifica-api, in the trace of whoever queued it', function () {
    config(['reminders.notifica_api.url' => 'https://notifica.test', 'reminders.notifica_api.key' => 'nt_test']);
    Http::fake(['notifica.test/*' => Http::response(['id' => 'm1', 'status' => 'queued'], 202)]);
    $queuedBy = Tracing::begin(CALLER_TRACE);

    // What the worker sees: the context restored from the job payload.
    $payload = Context::dehydrate();
    Context::flush();
    Context::hydrate($payload);

    $job = (new SendNotificaMessage(['channel' => 'email', 'to' => 'rita@example.com', 'template' => 'service_reminder', 'data' => [], 'dedupe_key' => 'k:email']))
        ->withFakeQueueInteractions();
    $job->handle();

    Http::assertSent(function (Request $request) use ($queuedBy) {
        $sent = TraceContext::parse($request->header('traceparent')[0] ?? null);

        return $sent !== null
            && $sent->traceId === $queuedBy->traceId
            && $sent->spanId !== $queuedBy->spanId
            && $sent->spanId === Context::get('span_id');
    });
});

it('logs the accepted message without the recipient', function () {
    config(['reminders.notifica_api.url' => 'https://notifica.test', 'reminders.notifica_api.key' => 'nt_test']);
    Http::fake(['notifica.test/*' => Http::response(['id' => 'm1', 'status' => 'queued'], 202)]);
    Log::spy();

    (new SendNotificaMessage(['channel' => 'email', 'to' => 'rita@example.com', 'template' => 'service_reminder', 'data' => [], 'dedupe_key' => 'k:email']))
        ->withFakeQueueInteractions()->handle();

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => $message === 'Lembrete entregue ao notifica-api.'
        && $context['notifica_message_id'] === 'm1'
        && ! str_contains(json_encode($context), 'rita@example.com'))->once();
});
