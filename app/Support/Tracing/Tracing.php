<?php

namespace App\Support\Tracing;

use Illuminate\Support\Facades\Context;

/**
 * The current span lives in Laravel's Context: trace_id and span_id are added to every
 * log line, and the whole context travels with each queued job, so a job continues the
 * trace of the request or command that dispatched it.
 */
final class Tracing
{
    private const HIDDEN_KEY = 'traceparent';

    /** Opens this process's span as a child of $traceparent (or of a new trace). */
    public static function begin(?string $traceparent = null): TraceContext
    {
        $span = TraceContext::parse($traceparent)?->child() ?? TraceContext::start();
        self::set($span);

        return $span;
    }

    /** Whether a span is already open in this process (request, command or job). */
    public static function active(): bool
    {
        $header = Context::getHidden(self::HIDDEN_KEY);

        return is_string($header) && TraceContext::parse($header) !== null;
    }

    /** The current span, starting a trace if there is none yet. */
    public static function current(): TraceContext
    {
        $header = Context::getHidden(self::HIDDEN_KEY);

        return TraceContext::parse(is_string($header) ? $header : null) ?? self::begin();
    }

    /** Opens a child of the current span (a queued job, a step worth its own span). */
    public static function childSpan(): TraceContext
    {
        $span = self::current()->child();
        self::set($span);

        return $span;
    }

    /**
     * Header to send on an outgoing call: the service opens its own span under ours.
     *
     * @return array{traceparent: string}
     */
    public static function outgoingHeaders(): array
    {
        return ['traceparent' => self::current()->header()];
    }

    private static function set(TraceContext $span): void
    {
        Context::add(['trace_id' => $span->traceId, 'span_id' => $span->spanId]);
        Context::addHidden(self::HIDDEN_KEY, $span->header());
    }
}
