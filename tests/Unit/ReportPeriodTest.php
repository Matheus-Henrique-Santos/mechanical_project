<?php

use App\Reports\ReportPeriod;
use Illuminate\Support\Carbon;

it('covers this month by default', function (?string $preset) {
    $period = ReportPeriod::resolve($preset, null, null, Carbon::parse('2026-12-05 23:59'));

    expect($period->preset)->toBe('mes')
        ->and($period->label())->toBe('01/12/2026 a 31/12/2026')
        ->and($period->start())->toBe('2026-12-01 00:00:00')
        ->and($period->end())->toBe('2027-01-01 00:00:00');
})->with([null, 'mes', 'qualquer']);

it('covers last month, across the year', function () {
    $period = ReportPeriod::resolve('anterior', null, null, Carbon::parse('2027-01-31'));

    expect($period->label())->toBe('01/12/2026 a 31/12/2026')
        ->and(ReportPeriod::resolve('anterior', null, null, Carbon::parse('2027-03-31'))->label())->toBe('01/02/2027 a 28/02/2027');
});

it('accepts a custom range of real days up to a year', function () {
    $period = ReportPeriod::resolve('personalizado', '2026-02-10', '2026-02-10', Carbon::parse('2026-12-05'));

    expect($period->preset)->toBe('personalizado')
        ->and($period->start())->toBe('2026-02-10 00:00:00')
        ->and($period->end())->toBe('2026-02-11 00:00:00');
});

it('falls back to this month on a range it cannot use', function (?string $from, ?string $to) {
    expect(ReportPeriod::resolve('personalizado', $from, $to, Carbon::parse('2026-12-05'))->preset)->toBe('mes');
})->with([
    'end before start' => ['2026-12-10', '2026-12-01'],
    'not a day' => ['2026-02-31', '2026-03-05'],
    'other format' => ['01/12/2026', '2026-12-05'],
    'longer than a year' => ['2025-01-01', '2026-12-05'],
    'missing end' => ['2026-12-01', null],
]);
