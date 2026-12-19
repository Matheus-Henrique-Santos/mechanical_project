<?php

namespace App\Notifications;

use App\Notifications\Concerns\KeepsTrying;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sends the customer the signed link to answer a quote. Plain values only, so
 * the queue worker never needs a workshop in context.
 */
class QuoteApprovalRequested extends Notification implements ShouldQueue
{
    use KeepsTrying, Queueable;

    public function __construct(
        public readonly string $workshopName,
        public readonly string $quoteNumber,
        public readonly string $vehicle,
        public readonly string $total,
        public readonly string $validUntil,
        public readonly string $approvalUrl,
    ) {
        $this->afterCommit();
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
        return (new MailMessage)
            ->subject("Orçamento {$this->quoteNumber} da {$this->workshopName}")
            ->greeting('Olá!')
            ->line("A {$this->workshopName} preparou o orçamento {$this->quoteNumber} para o seu {$this->vehicle}, no total de {$this->total}.")
            ->line('Confira cada item e aprove só o que quiser fazer.')
            ->action('Ver e responder o orçamento', $this->approvalUrl)
            ->line("O link vale até {$this->validUntil}.");
    }
}
