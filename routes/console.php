<?php

use Illuminate\Support\Facades\Schedule;

/*
| On cPanel a single cron entry drives everything:
|   * * * * * cd /home/USER/newsbird && php artisan schedule:run >> /dev/null 2>&1
*/

// Fill our own search index from the sources' RSS feeds (feeds hold only the last few hours).
Schedule::command('feeds:ingest')->everyTenMinutes()->withoutOverlapping(10);

Schedule::command('trackers:dispatch-due')->everyMinute()->withoutOverlapping();

// No supervisor on shared hosting: drain the database queue every minute instead.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=2')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();

Schedule::command('billing:end-canceled')->hourly();

Schedule::command('billing:remind-expiring')->dailyAt('10:00');

Schedule::command('trackers:generate-briefs')->dailyAt('07:00');

Schedule::command('queue:prune-failed --hours=168')->daily();
