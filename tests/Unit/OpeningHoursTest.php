<?php

use App\Agenda\OpeningHours;
use Carbon\CarbonImmutable;

it('covers intervals inside one working day only', function (string $start, string $end, bool $covered) {
    $hours = OpeningHours::of([1, 2, 3, 4, 5], '08:00', '18:00');

    expect($hours->covers(CarbonImmutable::parse($start), CarbonImmutable::parse($end)))->toBe($covered);
})->with([
    'whole day' => ['2026-12-07 08:00', '2026-12-07 18:00', true],
    'morning' => ['2026-12-07 09:15', '2026-12-07 10:45', true],
    'starts before opening' => ['2026-12-07 07:45', '2026-12-07 09:00', false],
    'ends after closing' => ['2026-12-07 17:00', '2026-12-07 18:15', false],
    'saturday is closed' => ['2026-12-12 09:00', '2026-12-12 10:00', false],
    'overnight' => ['2026-12-07 17:00', '2026-12-08 09:00', false],
]);

it('reads the times as PostgreSQL returns them', function () {
    $hours = OpeningHours::of(['6', '1', '1'], '07:30:00', '12:00:00');

    expect($hours->days)->toBe([1, 6])
        ->and($hours->opens)->toBe('07:30')
        ->and($hours->closes)->toBe('12:00')
        ->and($hours->storageDays())->toBe('1,6');
});

it('describes the hours in plain words', function (array $days, string $expected) {
    expect(OpeningHours::of($days, '08:00', '18:00')->describe())->toBe($expected);
})->with([
    [[1, 2, 3, 4, 5, 6], 'Segunda a sábado, 08:00–18:00'],
    [[1, 3, 5], 'Segunda, quarta e sexta, 08:00–18:00'],
    [[1, 2], 'Segunda e terça, 08:00–18:00'],
    [[7], 'Domingo, 08:00–18:00'],
]);

it('refuses impossible hours', function (array $days, string $opens, string $closes) {
    OpeningHours::of($days, $opens, $closes);
})->with([
    'no days' => [[], '08:00', '18:00'],
    'day 8' => [[8], '08:00', '18:00'],
    'closes before opening' => [[1], '18:00', '08:00'],
    'same time' => [[1], '08:00', '08:00'],
    'not a time' => [[1], '8h', '18:00'],
])->throws(InvalidArgumentException::class);
