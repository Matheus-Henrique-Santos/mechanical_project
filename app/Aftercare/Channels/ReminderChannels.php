<?php

namespace App\Aftercare\Channels;

use App\Enums\ContactChannel;
use App\Models\Customer;

/**
 * Picks how a customer is reminded: WhatsApp when they prefer it, have a mobile
 * number and notifica-api is the driver; otherwise e-mail when they have one.
 */
final class ReminderChannels
{
    /**
     * @return array{0: ReminderChannel, 1: string}|null channel and recipient; null when there is no way to reach them
     */
    public function for(Customer $customer): ?array
    {
        $driver = (string) config('reminders.driver', 'mail');
        $mobile = $customer->phone !== null && preg_match('/^[1-9]{2}9\d{8}$/', $customer->phone) === 1;

        if ($driver === 'notifica-api' && $customer->preferred_channel === ContactChannel::WhatsApp && $mobile) {
            return [new NotificaApiReminderChannel('whatsapp'), '+55'.$customer->phone];
        }

        if ($customer->email === null || $customer->email === '') {
            return null;
        }

        return [match ($driver) {
            'notifica-api' => new NotificaApiReminderChannel('email'),
            'log' => new LogReminderChannel,
            default => new MailReminderChannel,
        }, $customer->email];
    }
}
