<?php

namespace App\Aftercare\Channels;

/**
 * What a service reminder says, in plain values (queue workers have no workshop
 * in context). The dedupe key is the same reservation that keeps it sent once, and
 * the notice id is its row: a channel that gives up marks it as failed.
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
        public int $noticeId,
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
