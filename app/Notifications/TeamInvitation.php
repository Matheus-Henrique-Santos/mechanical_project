<?php

namespace App\Notifications;

use App\Notifications\Concerns\KeepsTrying;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Carries plain values instead of the Invitation model: the queue worker has no
 * workshop in context, so a workshop-scoped model could not be re-hydrated there.
 */
class TeamInvitation extends Notification implements ShouldQueue
{
    use KeepsTrying, Queueable;

    public function __construct(
        public readonly string $acceptUrl,
        public readonly string $workshopName,
        public readonly string $inviterName,
        public readonly string $roleLabel,
        public readonly CarbonImmutable $expiresAt,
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
            ->subject("Convite para a equipe {$this->workshopName} no Torque")
            ->greeting('Olá!')
            ->line("{$this->inviterName} convidou você para a equipe {$this->workshopName} como {$this->roleLabel}.")
            ->action('Aceitar convite', $this->acceptUrl)
            ->line('O link vale até '.$this->expiresAt->format('d/m/Y H:i').' e só pode ser usado uma vez.')
            ->line('Se você não esperava este convite, ignore este e-mail.');
    }
}
