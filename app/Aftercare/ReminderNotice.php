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
    ) {}

    public static function fromRow(stdClass $row): self
    {
        return new self(
            byWhatsApp: $row->channel === 'whatsapp',
            sentAt: Carbon::parse($row->sent_at),
            failed: $row->failed_at !== null,
            willRetry: $row->failed_at !== null && (int) $row->attempts < ReminderNotices::MAX_ATTEMPTS,
        );
    }

    public function description(): string
    {
        $channel = $this->byWhatsApp ? 'WhatsApp' : 'e-mail';
        $day = $this->sentAt->format('d/m/Y');

        return match (true) {
            $this->willRetry => "O aviso por {$channel} de {$day} não saiu: uma nova tentativa será feita na próxima rotina diária.",
            $this->failed => "O aviso por {$channel} não saiu, a última tentativa foi em {$day}: avise o cliente por telefone.",
            default => "Aviso enviado por {$channel} em {$day}.",
        };
    }
}
