<?php

namespace App\Notifications\Concerns;

/**
 * Queued e-mails outlive a mail server that is down for a few hours: six attempts
 * over about five hours, whatever the worker's own --tries says.
 */
trait KeepsTrying
{
    public int $tries = 6;

    /**
     * @return list<int> seconds before each new attempt
     */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 10_800];
    }
}
