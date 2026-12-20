<?php

namespace App\Notifications;

use App\Notifications\Concerns\KeepsTrying;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the shop the customer answered a quote. Plain values only: the queue
 * worker has no workshop in context to re-hydrate a workshop-scoped quote.
 */
class QuoteAnswered extends Notification implements ShouldQueue
{
    use KeepsTrying, Queueable;

    public function __construct(
        public readonly string $quoteNumber,
        public readonly string $customerName,
        public readonly string $vehicle,
        public readonly string $outcome,
        public readonly string $approvedTotal,
        public readonly string $quoteUrl,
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
            ->subject("Orçamento {$this->quoteNumber} {$this->outcome} por {$this->customerName}")
            ->greeting('Olá!')
            ->line("{$this->customerName} respondeu o orçamento {$this->quoteNumber} ({$this->vehicle}): {$this->outcome}.")
            ->line("Total aprovado: {$this->approvedTotal}.")
            ->action('Ver orçamento', $this->quoteUrl);
    }
}
