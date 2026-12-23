<?php

namespace App\Http\Middleware;

use App\Support\Tracing\Tracing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Continues the caller's W3C trace (traceparent header) or starts one for this request. */
class TraceRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        Tracing::begin($request->headers->get('traceparent'));

        return $next($request);
    }
}
