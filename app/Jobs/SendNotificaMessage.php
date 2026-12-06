<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * POST /v1/messages on notifica-api. Connection errors and 5xx are retried with
 * backoff under the same Idempotency-Key; a 4xx is a bad request that retrying
 * will not fix, so the job fails at once.
 */
class SendNotificaMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    /**
     * @param  array{channel: string, to: string, template: string, data: array<string, string|null>, dedupe_key: string}  $payload
     */
    public function __construct(public readonly array $payload) {}

    public function handle(): void
    {
        try {
            $response = Http::baseUrl((string) config('reminders.notifica_api.url'))
                ->withToken((string) config('reminders.notifica_api.key'))
                ->withHeaders(['Idempotency-Key' => $this->payload['dedupe_key']])
                ->acceptJson()
                ->timeout((int) config('reminders.notifica_api.timeout', 5))
                ->post('/v1/messages', $this->payload);
        } catch (ConnectionException $e) {
            throw new RuntimeException('notifica-api fora do ar: '.$e->getMessage(), previous: $e);
        }

        if ($response->serverError()) {
            throw new RuntimeException("notifica-api respondeu {$response->status()}; nova tentativa.");
        }

        if ($response->clientError()) {
            $this->fail(new RuntimeException("notifica-api recusou o lembrete ({$response->status()}): {$response->body()}"));
        }
    }
}
