<?php

namespace App\Aftercare\Channels;

/**
 * One way of delivering a service reminder. Called inside the transaction that
 * reserves the reminder, so implementations hand the work to the queue after
 * commit and never send from a reservation that was rolled back.
 */
interface ReminderChannel
{
    /** Stored with the reservation: "mail" or "whatsapp". */
    public function key(): string;

    public function deliver(ReminderMessage $message, string $recipient): void;
}
