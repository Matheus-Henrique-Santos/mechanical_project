<?php

namespace App\Scheduling;

use App\Agenda\BayAgenda;
use App\Exceptions\BookingRuleViolation;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\ServiceOrder;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;

/**
 * The agenda in this database (the default driver): BayAgenda checks the rules and
 * PostgreSQL's exclusion constraint is the last word on overlaps.
 */
final readonly class LocalBayScheduler implements BayScheduler
{
    public function __construct(private BayAgenda $agenda) {}

    public function availability(Bay $bay, CarbonInterface $day, int $minutes): array
    {
        return $this->agenda->freeStarts($bay, $day, $minutes);
    }

    public function book(BookingRequest $request): Booking
    {
        $key = $request->idempotencyKey;

        if ($key !== null && ($existing = $this->agenda->bookingWithKey($key)) !== null) {
            return self::replay($existing, $request);
        }

        try {
            return $this->agenda->book(
                $request->bay,
                $request->startsAt,
                $request->endsAt,
                $request->order,
                $request->notes,
                $request->actor,
                $key,
            );
        } catch (QueryException $exception) {
            // Two identical requests raced: the unique key let one through, return its booking.
            if ($key !== null && ($existing = $this->agenda->bookingWithKey($key)) !== null) {
                return self::replay($existing, $request);
            }

            throw $exception;
        }
    }

    public function move(Booking $booking, Bay $bay, CarbonInterface $startsAt, CarbonInterface $endsAt, ?ServiceOrder $order = null, ?string $notes = null): Booking
    {
        return $this->agenda->reschedule($booking, $bay, $startsAt, $endsAt, $order, $notes);
    }

    public function cancel(Booking $booking): void
    {
        $this->agenda->cancel($booking);
    }

    /** The booking a key already produced, as long as it is what is being asked again. */
    public static function replay(Booking $existing, BookingRequest $request): Booking
    {
        if (! $request->matches($existing)) {
            throw BookingRuleViolation::idempotencyKeyReused();
        }

        return $existing;
    }
}
