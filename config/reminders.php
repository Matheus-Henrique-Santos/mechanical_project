<?php

return [

    /*
    | How service reminders reach customers: "mail" (Laravel mail, the default),
    | "log" (written to the log only, for development) or "notifica-api" (the
    | notifications service, which also delivers WhatsApp). Without notifica-api a
    | customer who prefers WhatsApp gets the e-mail. See App\Aftercare\Channels.
    */
    'driver' => env('NOTIFY_DRIVER', 'mail'),

    'notifica_api' => [
        'url' => rtrim((string) env('NOTIFICA_API_URL', 'http://localhost:8075'), '/'),
        'key' => env('NOTIFICA_API_KEY'),
        'timeout' => (int) env('NOTIFICA_API_TIMEOUT', 5),
        // Template registered in notifica-api for both channels.
        'template' => env('NOTIFICA_API_REMINDER_TEMPLATE', 'service_reminder'),
    ],

];
