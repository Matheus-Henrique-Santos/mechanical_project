<?php

namespace App\Scheduling;

use App\Models\Bay;
use App\Models\Booking;
use App\Models\ServiceOrder;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** What a person asks the agenda for: a bay, an interval and, optionally, the order it serves. */
final readonly class BookingRequest
{
    public CarbonImmutable $startsAt;

    public CarbonImmutable $endsAt;

    public function __construct(
        public Bay $bay,
        CarbonInterface $startsAt,
        CarbonInterface $endsAt,
        public ?ServiceOrder $order = null,
        public ?string $notes = null,
        public ?User $actor = null,
        /** Same key, same booking: a retried request never books twice. */
        public ?string $idempotencyKey = null,
    ) {
        $this->startsAt = CarbonImmutable::instance($startsAt)->setSecond(0)->setMicrosecond(0);
        $this->endsAt = CarbonImmutable::instance($endsAt)->setSecond(0)->setMicrosecond(0);
    }

    /** Whether an existing booking is what this request asks for (to tell a retry from a reused key). */
    public function matches(Booking $booking): bool
    {
        return $booking->bay_id === $this->bay->id
            && $booking->starts_at->equalTo($this->startsAt)
            && $booking->ends_at->equalTo($this->endsAt)
            && $booking->service_order_id === $this->order?->id;
    }
}
