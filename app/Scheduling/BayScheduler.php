<?php

namespace App\Scheduling;

use App\Exceptions\BookingRuleViolation;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\ServiceOrder;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The bay agenda as the rest of the app sees it. Screens and orders book, move and
 * cancel only through this contract, so where the agenda lives is a configuration
 * choice (config/scheduling.php): LocalBayScheduler keeps it in this database,
 * AgendaApiBayScheduler confirms every change with the external agenda service.
 *
 * Every driver keeps a local Booking for each reservation (the week grid reads them)
 * and refuses anything the agenda does not allow with a BookingRuleViolation, whose
 * message is shown to the person as is.
 */
interface BayScheduler
{
    /**
     * Start times on $day (15-minute grid, opening hours, other bookings) where a
     * booking of $minutes fits in $bay.
     *
     * @return list<CarbonImmutable>
     *
     * @throws BookingRuleViolation
     */
    public function availability(Bay $bay, CarbonInterface $day, int $minutes): array;

    /**
     * Books the slot. Asking again with the same idempotency key returns the same
     * booking; the same key for a different slot is refused.
     *
     * @throws BookingRuleViolation
     */
    public function book(BookingRequest $request): Booking;

    /**
     * Moves a booking to another time and/or bay; its own slot never counts as a clash.
     *
     * @throws BookingRuleViolation
     */
    public function move(Booking $booking, Bay $bay, CarbonInterface $startsAt, CarbonInterface $endsAt, ?ServiceOrder $order = null, ?string $notes = null): Booking;

    /** Frees the slot. Cancelling what is already gone elsewhere is not an error. */
    public function cancel(Booking $booking): void;
}
