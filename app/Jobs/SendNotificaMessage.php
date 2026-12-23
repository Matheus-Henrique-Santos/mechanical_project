<?php

namespace App\Jobs;

use App\Aftercare\ReminderNotices;
use App\Aftercare\ReminderTicket;
use App\Support\Tracing\Tracing;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * POST /v1/messages on notifica-api. Connection errors and 5xx are retried with
 * backoff under the same Idempotency-Key. 408 and 429 mean "not now": the job goes
 * back to the queue for as long as Retry-After asks (capped at an hour). Any other
 * 4xx is a bad request that retrying will not fix, so the job fails at once.
 */
class SendNotificaMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    private const MAX_RETRY_AFTER = 3600;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    /**
     * @param  array{channel: string, to: string, template: string, data: array<string, string|null>, dedupe_key: string}  $payload
     */
    public function __construct(public readonly array $payload, public readonly ?ReminderTicket $ticket = null) {}

    /** Given up on: the next daily run sends it again, under the same Idempotency-Key. */
    public function failed(?Throwable $exception): void
    {
        // isset: a job queued by an older release has no such property.
        if (isset($this->ticket)) {
            app(ReminderNotices::class)->markFailed($this->ticket);
        }
    }

    public function handle(): void
    {
        // The job continues the trace of the request or command that queued it, in a span
        // of its own; notifica-api continues it again in the worker that sends the message.
        Tracing::childSpan();

        if (isset($this->ticket) && ! app(ReminderNotices::class)->stillValid($this->ticket)) {
            return;
        }

        try {
            $response = Http::baseUrl((string) config('reminders.notifica_api.url'))
                ->withToken((string) config('reminders.notifica_api.key'))
                ->withHeaders(['Idempotency-Key' => $this->payload['dedupe_key'], ...Tracing::outgoingHeaders()])
                ->acceptJson()
                ->timeout((int) config('reminders.notifica_api.timeout', 5))
                ->post('/v1/messages', $this->payload);
        } catch (ConnectionException $e) {
            throw new RuntimeException('notifica-api fora do ar: '.$e->getMessage(), previous: $e);
        }

        if ($response->serverError()) {
            throw new RuntimeException("notifica-api respondeu {$response->status()}; nova tentativa.");
        }

        if (in_array($response->status(), [408, 429], true)) {
            $this->release($this->retryAfter($response));

            return;
        }

        if ($response->clientError()) {
            $this->fail(new RuntimeException("notifica-api recusou o lembrete ({$response->status()}): {$response->body()}"));

            return;
        }

        // No recipient in the log: the message id and the trace_id are enough to follow it.
        Log::info('Lembrete entregue ao notifica-api.', [
            'notifica_message_id' => $response->json('id'),
            'notifica_status' => $response->json('status'),
            'channel' => $this->payload['channel'],
        ]);
    }

    /** Seconds to wait as the server asked (delta or HTTP date), else the usual backoff. */
    private function retryAfter(Response $response): int
    {
        $header = trim($response->header('Retry-After'));
        $seconds = null;

        if (ctype_digit($header)) {
            $seconds = (int) $header;
        } elseif ($header !== '' && ($at = strtotime($header)) !== false) {
            $seconds = $at - now()->getTimestamp();
        }

        if ($seconds === null) {
            $seconds = $this->backoff[min(max($this->attempts() - 1, 0), count($this->backoff) - 1)];
        }

        return max(1, min($seconds, self::MAX_RETRY_AFTER));
    }
}
