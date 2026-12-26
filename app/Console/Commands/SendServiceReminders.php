<?php

namespace App\Console\Commands;

use App\Aftercare\ReminderDispatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/** Daily: marks due revision reminders of every workshop and e-mails the customers, once. */
class SendServiceReminders extends Command
{
    protected $signature = 'reminders:send {--date= : Day to run for (YYYY-MM-DD), today by default}';

    protected $description = 'Mark due service reminders and e-mail the customers (idempotent)';

    public function handle(ReminderDispatcher $dispatcher): int
    {
        $date = $this->option('date');

        if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            $this->error('Use a data no formato AAAA-MM-DD.');

            return self::INVALID;
        }

        $today = is_string($date) ? Carbon::parse($date, config('app.timezone')) : Carbon::today(config('app.timezone'));

        $result = $dispatcher->run($today);

        $this->info("{$result['due']} lembrete(s) vencido(s), {$result['notified']} aviso(s) enfileirado(s) (e-mail ou WhatsApp).");
        // In the log too: run by the scheduler, nothing else keeps it.
        Log::info('reminders:send concluído', ['date' => $today->toDateString(), 'due' => $result['due'], 'notified' => $result['notified']]);

        return self::SUCCESS;
    }
}
