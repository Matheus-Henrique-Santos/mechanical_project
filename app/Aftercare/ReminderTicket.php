<?php

namespace App\Aftercare;

/**
 * What a queued message carries to prove it is still the one to send: the row it
 * reserved and which of the daily attempts it belongs to.
 */
final readonly class ReminderTicket
{
    public function __construct(
        public int $noticeId,
        public int $attempt,
    ) {}
}
