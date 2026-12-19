<?php

namespace App\Notifications;

use App\Aftercare\ReminderNotices;
use App\Aftercare\ReminderTicket;
use App\Notifications\Concerns\KeepsTrying;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Throwable;

/**
 * Tells the customer it is time to bring the car back. Plain values only: the
 * queue worker has no workshop in context to re-hydrate workshop-scoped models.
 */
class ServiceReminderDue extends Notification implements ShouldQueue
{
    use KeepsTrying, Queueable;

    public function __construct(
        public readonly string $workshopName,
        public readonly ?string $workshopPhone,
        public readonly string $customerName,
        public readonly string $vehicle,
        public readonly string $reason,
        public readonly string $due,
        public readonly ?ReminderTicket $ticket = null,
    ) {
        $this->afterCommit();
    }

    /** Every attempt failed: the next daily run sends it again. */
    public function failed(?Throwable $exception): void
    {
        // isset: a job queued by an older release has no such property.
        if (isset($this->ticket)) {
            app(ReminderNotices::class)->markFailed($this->ticket);
        }
    }

    /** Checked by the worker right before sending: an old failure run again must not repeat the message. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return ! isset($this->ticket) || app(ReminderNotices::class)->stillValid($this->ticket);
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject("{$this->workshopName}: hora da revisão do seu {$this->vehicle}")
            ->greeting("Olá, {$this->customerName}!")
            ->line("Está na hora de trazer o {$this->vehicle} de volta: {$this->reason}.")
            ->line("Previsto para {$this->due}, o que vier primeiro.");

        if ($this->workshopPhone !== null) {
            $mail->line("Agende pelo telefone {$this->workshopPhone}.");
        }

        return $mail->salutation("Até breve,\n{$this->workshopName}");
    }
}
