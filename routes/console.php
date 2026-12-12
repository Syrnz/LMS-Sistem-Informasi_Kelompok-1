<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('lms:quiz-finalize-expired')->everyMinute()->withoutOverlapping();
Schedule::command('lms:prune-notifications')->daily()->withoutOverlapping();
