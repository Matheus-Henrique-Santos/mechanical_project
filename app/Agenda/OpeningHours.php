<?php

namespace App\Agenda;

use App\Models\Workshop;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * When the workshop is open: the same hours on every working day, in local time.
 */
final readonly class OpeningHours
{
    /** ISO day numbers, 1 = Monday ... 7 = Sunday. */
    public const DAY_NAMES = [1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo'];

    /**
     * @param  list<int>  $days  ISO days of the week, sorted, no repeats
     * @param  string  $opens  "HH:MM"
     * @param  string  $closes  "HH:MM", after $opens
     */
    private function __construct(
        public array $days,
        public string $opens,
        public string $closes,
    ) {}

    /**
     * @param  array<int|string>  $days
     */
    public static function of(array $days, string $opens, string $closes): self
    {
        $days = array_values(array_unique(array_map('intval', $days)));
        sort($days);

        if ($days === [] || min($days) < 1 || max($days) > 7) {
            throw new InvalidArgumentException('Escolha ao menos um dia de funcionamento.');
        }

        $opens = self::normalizeTime($opens);
        $closes = self::normalizeTime($closes);

        if ($closes <= $opens) {
            throw new InvalidArgumentException('O horário de fechamento deve ser depois da abertura.');
        }

        return new self($days, $opens, $closes);
    }

    public static function fromWorkshop(Workshop $workshop): self
    {
        return self::of(explode(',', $workshop->working_days), $workshop->opens_at, $workshop->closes_at);
    }

    public function isOpenOn(CarbonInterface $day): bool
    {
        return in_array($day->dayOfWeekIso, $this->days, true);
    }

    /** Whether [start, end) fits inside one working day. */
    public function covers(CarbonInterface $start, CarbonInterface $end): bool
    {
        return $start->isSameDay($end)
            && $this->isOpenOn($start)
            && $start->format('H:i') >= $this->opens
            && $end->format('H:i') <= $this->closes;
    }

    /** "Segunda a sábado, 08:00–18:00" or "Segunda, quarta e sexta, 08:00–12:00". */
    public function describe(): string
    {
        $names = array_map(fn (int $day): string => self::DAY_NAMES[$day], $this->days);
        $consecutive = $this->days === range($this->days[0], $this->days[count($this->days) - 1]);

        if (count($names) === 1) {
            $label = $names[0];
        } elseif ($consecutive && count($names) > 2) {
            $label = $names[0].' a '.mb_strtolower($names[count($names) - 1]);
        } else {
            $last = array_pop($names);
            $label = implode(', ', array_map(fn (string $name, int $i): string => $i === 0 ? $name : mb_strtolower($name), $names, array_keys($names))).' e '.mb_strtolower($last);
        }

        return "{$label}, {$this->opens}–{$this->closes}";
    }

    /** "1,2,3,4,5": how the working days are stored on the workshop. */
    public function storageDays(): string
    {
        return implode(',', $this->days);
    }

    private static function normalizeTime(string $time): string
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:\d{2})?$/', trim($time), $match) !== 1) {
            throw new InvalidArgumentException("Horário inválido: {$time}.");
        }

        return "{$match[1]}:{$match[2]}";
    }
}
