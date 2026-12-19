<?php

namespace App\Aftercare;

use Illuminate\Support\Carbon;
use stdClass;

/** What became of the last message sent to the customer about a reminder. */
final readonly class ReminderNotice
{
    private function __construct(
        public bool $byWhatsApp,
        public Carbon $sentAt,
        public bool $failed,
        public bool $willRetry,
        public bool $gaveUp,
    ) {}

    /** $dueKey is what the reminder is due for now: snoozed since, the old message is not sent again. */
    public static function fromRow(stdClass $row, ?string $dueKey): self
    {
        $failed = $row->failed_at !== null;
        $spent = (int) $row->attempts >= ReminderNotices::MAX_ATTEMPTS;

        return new self(
            byWhatsApp: $row->channel === 'whatsapp',
            sentAt: Carbon::parse($row->sent_at),
            failed: $failed,
            willRetry: $failed && ! $spent && $row->due_key === $dueKey,
            gaveUp: $failed && $spent,
        );
    }

    public function description(): string
    {
        $channel = $this->byWhatsApp ? 'WhatsApp' : 'e-mail';
        $day = $this->sentAt->format('d/m/Y');

        return match (true) {
            $this->willRetry => "O aviso por {$channel} de {$day} não saiu: uma nova tentativa será feita na próxima rotina diária.",
            $this->gaveUp => "O aviso por {$channel} não saiu, a última tentativa foi em {$day}: avise o cliente por telefone.",
            $this->failed => "O aviso por {$channel} de {$day} não saiu.",
            default => "Aviso enviado por {$channel} em {$day}.",
        };
    }
}
