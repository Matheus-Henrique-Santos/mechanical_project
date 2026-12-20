<?php

namespace App\Aftercare\Channels;

use App\Aftercare\ReminderTicket;

/**
 * What a service reminder says, in plain values (queue workers have no workshop
 * in context). The dedupe key is the same reservation that keeps it sent once, and
 * the ticket points to its row: a channel that gives up marks it as failed.
 */
final readonly class ReminderMessage
{
    public function __construct(
        public string $dedupeKey,
        public string $workshopName,
        public ?string $workshopPhone,
        public string $customerName,
        public string $vehicle,
        public string $reason,
        public string $due,
        public ReminderTicket $ticket,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'workshop_name' => $this->workshopName,
            'workshop_phone' => $this->workshopPhone,
            'customer_name' => $this->customerName,
            'vehicle' => $this->vehicle,
            'reason' => $this->reason,
            'due' => $this->due,
        ];
    }
}
