<?php

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Stringable;

// Revision reminders: marked due and e-mailed once per due target, so a rerun is harmless.
// The command logs its own result; a failed run is logged here with what it printed, which
// the scheduler would otherwise send to /dev/null.
Schedule::command('reminders:send')
    ->dailyAt('08:10')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer()
    ->onFailureWithOutput(function (Stringable $output): void {
        Log::error('reminders:send falhou', ['output' => (string) $output->trim()->limit(2000)]);
    });
