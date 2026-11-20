<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Process queued jobs (exports, mail, notifications) on hosts without a
 * long-running worker, e.g. cPanel. A single cron entry is enough:
 *   * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
 * Each run drains the queue and exits before the next minute's run starts.
 */
Schedule::command('queue:work --queue=mail,default --stop-when-empty --tries=3 --timeout=50 --max-time=55')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->name('process-queued-jobs');
