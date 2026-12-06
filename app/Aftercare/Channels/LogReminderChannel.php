<?php

namespace App\Aftercare\Channels;

use Illuminate\Support\Facades\Log;

/** Development: the reminder is only written to the log. */
final class LogReminderChannel implements ReminderChannel
{
    public function key(): string
    {
        return 'mail';
    }

    public function deliver(ReminderMessage $message, string $recipient): void
    {
        Log::info('Lembrete de revisão (NOTIFY_DRIVER=log)', ['to' => $recipient, 'dedupe_key' => $message->dedupeKey] + $message->toArray());
    }
}
