<?php

use Illuminate\Support\Facades\Schedule;

// Revision reminders: marked due and e-mailed once per due target, so a rerun is harmless.
Schedule::command('reminders:send')
    ->dailyAt('08:10')
    ->timezone('America/Sao_Paulo')
    ->withoutOverlapping()
    ->onOneServer();
