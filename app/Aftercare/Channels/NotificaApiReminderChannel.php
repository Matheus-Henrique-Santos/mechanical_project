<?php

namespace App\Aftercare\Channels;

use App\Jobs\SendNotificaMessage;

/**
 * The notifica-api service, by e-mail or WhatsApp. The HTTP call runs in a queued
 * job after commit, with retries; the dedupe key makes a retried call harmless.
 */
final readonly class NotificaApiReminderChannel implements ReminderChannel
{
    /** @param  'email'|'whatsapp'  $channel  as notifica-api names it */
    public function __construct(private string $channel) {}

    public function key(): string
    {
        return $this->channel === 'whatsapp' ? 'whatsapp' : 'mail';
    }

    public function deliver(ReminderMessage $message, string $recipient): void
    {
        SendNotificaMessage::dispatch([
            'channel' => $this->channel,
            'to' => $recipient,
            'template' => (string) config('reminders.notifica_api.template'),
            'data' => $message->toArray(),
            'dedupe_key' => $message->dedupeKey.':'.$this->channel,
        ], $message->noticeId)->afterCommit();
    }
}
