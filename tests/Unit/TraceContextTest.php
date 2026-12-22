<?php

use App\Support\Tracing\TraceContext;

it('reads a valid traceparent and opens a child in the same trace', function () {
    $parent = TraceContext::parse('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01');

    expect($parent->traceId)->toBe('4bf92f3577b34da6a3ce929d0e0e4736')
        ->and($parent->spanId)->toBe('00f067aa0ba902b7')
        ->and($parent->header())->toBe('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01');

    $child = $parent->child();
    expect($child->traceId)->toBe($parent->traceId)
        ->and($child->spanId)->not->toBe($parent->spanId)
        ->and(TraceContext::parse($child->header()))->not->toBeNull();
});

it('keeps only the sampled flag and accepts later versions with extra fields', function () {
    expect(TraceContext::parse('01-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-ff-extra')->flags)->toBe('01')
        ->and(TraceContext::parse('00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-02')->flags)->toBe('00');
});

it('refuses anything outside the spec', function (?string $header) {
    expect(TraceContext::parse($header))->toBeNull();
})->with([
    'missing' => [null],
    'empty' => [''],
    'junk' => ['lixo'],
    'uppercase' => ['00-4BF92F3577B34DA6A3CE929D0E0E4736-00f067aa0ba902b7-01'],
    'zero trace' => ['00-00000000000000000000000000000000-00f067aa0ba902b7-01'],
    'zero span' => ['00-4bf92f3577b34da6a3ce929d0e0e4736-0000000000000000-01'],
    'version ff' => ['ff-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01'],
    'version 00 with extra fields' => ['00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01-x'],
    'trailing newline' => ["00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01\nX: y"],
]);

it('starts new sampled traces with distinct ids', function () {
    $a = TraceContext::start();
    $b = TraceContext::start();

    expect($a->traceId)->toMatch('/^[0-9a-f]{32}$/')
        ->and($a->spanId)->toMatch('/^[0-9a-f]{16}$/')
        ->and($a->flags)->toBe('01')
        ->and($a->traceId)->not->toBe($b->traceId);
});
