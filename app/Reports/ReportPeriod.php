<?php

namespace App\Reports;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Throwable;

/**
 * The days a report covers, inclusive, in the workshop's time zone: this month,
 * last month or a custom range (up to a year). Anything unreadable falls back to
 * this month instead of failing the page.
 */
final class ReportPeriod
{
    public const MAX_DAYS = 366;

    private function __construct(
        public readonly string $preset,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
    ) {}

    public static function resolve(?string $preset, ?string $from, ?string $to, CarbonInterface $today): self
    {
        $today = CarbonImmutable::parse($today->toDateString());

        if ($preset === 'anterior') {
            $month = $today->startOfMonth()->subMonthNoOverflow();

            return new self('anterior', $month, $month->endOfMonth()->startOfDay());
        }

        if ($preset === 'personalizado') {
            $start = self::date($from);
            $end = self::date($to);

            if ($start !== null && $end !== null && $start <= $end && $start->diffInDays($end) < self::MAX_DAYS) {
                return new self('personalizado', $start, $end);
            }
        }

        return new self('mes', $today->startOfMonth(), $today->endOfMonth()->startOfDay());
    }

    /** First instant covered, for timestamp columns stored in the app time zone. */
    public function start(): string
    {
        return $this->from->startOfDay()->toDateTimeString();
    }

    /** First instant after the period (exclusive bound). */
    public function end(): string
    {
        return $this->to->addDay()->startOfDay()->toDateTimeString();
    }

    /** "01/12/2026 a 31/12/2026" */
    public function label(): string
    {
        return $this->from->format('d/m/Y').' a '.$this->to->format('d/m/Y');
    }

    private static function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }

        // createFromFormat rolls 2026-02-31 over to March: only real days are accepted.
        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value ? $date : null;
    }
}
