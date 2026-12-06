<?php

return [

    /*
    | Who keeps the bay agenda: "local" (this database, the default) or "agenda-api"
    | (an external agenda service; bookings are confirmed there and mirrored here so
    | the screens keep working). See App\Scheduling\BayScheduler.
    */
    'driver' => env('SCHEDULING_DRIVER', 'local'),

    'agenda_api' => [
        'url' => rtrim((string) env('AGENDA_API_URL', 'http://localhost:8070'), '/'),
        'key' => env('AGENDA_API_KEY'),
        // Shared secret of the webhooks the agenda sends to /api/webhooks/agenda.
        'webhook_secret' => env('AGENDA_API_WEBHOOK_SECRET'),
        'timeout' => (int) env('AGENDA_API_TIMEOUT', 5),
        // Extra attempts on connection errors and 5xx answers.
        'retries' => (int) env('AGENDA_API_RETRIES', 2),
        // Webhooks older (or newer) than this many seconds are refused, against replays.
        'webhook_tolerance' => 300,
    ],

];
