<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

<<<<<<< HEAD
Schedule::command('lms:quiz-finalize-expired')->everyMinute()->withoutOverlapping();
=======
Schedule::command('lms:expire-quiz-attempts')
    ->everyMinute()
    ->withoutOverlapping(2);
>>>>>>> develop
