<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Follow-up reminders. Also refreshed whenever the dashboard or task list is opened.
// To run on a server, add the cron entry: * * * * * php /path/to/artisan schedule:run
Schedule::command('tasks:generate')->dailyAt('06:00');
