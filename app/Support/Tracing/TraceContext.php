<?php

namespace App\Support\Tracing;

/**
 * One span of a W3C Trace Context (https://www.w3.org/TR/trace-context/): the value of
 * the traceparent header. Torque continues the trace a caller sent, or starts one, and
 * passes it on to the services it calls (notifica-api), so one trace_id follows a
 * request or a scheduled run from Torque's log to the service's.
 */
final readonly class TraceContext
{
    private function __construct(
        public string $traceId,
        public string $spanId,
        public string $flags,
    ) {}

    /** A new trace (sampled). */
    public static function start(): self
    {
        return new self(self::randomHex(16), self::randomHex(8), '01');
    }

    /**
     * Reads a traceparent; anything outside the spec (uppercase, zeroed ids, version ff,
     * wrong length) is null, so the caller starts a new trace instead of passing junk on.
     */
    public static function parse(?string $header): ?self
    {
        $header = trim((string) $header);
        $pattern = '/^(?<v>[0-9a-f]{2})-(?<t>[0-9a-f]{32})-(?<s>[0-9a-f]{16})-(?<f>[0-9a-f]{2})(?<rest>-.*)?$/D';

        if (! preg_match($pattern, $header, $m) || $m['v'] === 'ff') {
            return null;
        }
        // Version 00 has an exact length; later versions may append fields after "-".
        if ($m['v'] === '00' && isset($m['rest']) && $m['rest'] !== '') {
            return null;
        }
        if (trim($m['t'], '0') === '' || trim($m['s'], '0') === '') {
            return null;
        }

        // We emit version 00, where only the "sampled" bit is defined.
        $flags = (((int) hexdec($m['f'])) & 1) === 1 ? '01' : '00';

        return new self($m['t'], $m['s'], $flags);
    }

    /** A new span in the same trace. */
    public function child(): self
    {
        return new self($this->traceId, self::randomHex(8), $this->flags);
    }

    public function header(): string
    {
        return "00-{$this->traceId}-{$this->spanId}-{$this->flags}";
    }

    private static function randomHex(int $bytes): string
    {
        do {
            $hex = bin2hex(random_bytes($bytes));
        } while (trim($hex, '0') === '');

        return $hex;
    }
}
