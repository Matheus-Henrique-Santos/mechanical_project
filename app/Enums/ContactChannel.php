<?php

namespace App\Enums;

/** How a customer prefers to hear from the workshop (service reminders). */
enum ContactChannel: string
{
    case Email = 'email';
    case WhatsApp = 'whatsapp';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'E-mail',
            self::WhatsApp => 'WhatsApp',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $channel) {
            $options[$channel->value] = $channel->label();
        }

        return $options;
    }
}
