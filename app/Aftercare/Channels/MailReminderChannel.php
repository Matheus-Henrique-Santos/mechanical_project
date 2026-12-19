<?php

namespace App\Aftercare\Channels;

use App\Notifications\ServiceReminderDue;
use Illuminate\Support\Facades\Notification;

/** Laravel mail, queued after commit. The default. */
final class MailReminderChannel implements ReminderChannel
{
    public function key(): string
    {
        return 'mail';
    }

    public function deliver(ReminderMessage $message, string $recipient): void
    {
        Notification::route('mail', $recipient)->notify(new ServiceReminderDue(
            workshopName: $message->workshopName,
            workshopPhone: $message->workshopPhone,
            customerName: $message->customerName,
            vehicle: $message->vehicle,
            reason: $message->reason,
            due: $message->due,
            noticeId: $message->noticeId,
        ));
    }
}
