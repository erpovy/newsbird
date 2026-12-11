<?php

use App\Models\ActivityLog;
use Illuminate\Support\Facades\Schedule;

/*
| On cPanel a single cron entry drives everything:
|   * * * * * cd /home/USER/newsbird && php artisan schedule:run >> /dev/null 2>&1
*/

// Fill our own search index from the sources' RSS feeds (feeds hold only the last few hours).
Schedule::command('feeds:ingest')->everyTenMinutes()->withoutOverlapping(10);

// Fill the archive from the sources' sitemaps in small batches; once caught up it only rereads changed files.
Schedule::command('archive:crawl')->everyFiveMinutes()->withoutOverlapping(30)->runInBackground();

// Sitemap entries edited after their month only know that month; read their pages for the real date.
Schedule::command('archive:fill-dates')->everyMinute()->withoutOverlapping(10)->runInBackground();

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

// Every request adds an activity row; keep only the last ActivityLog::RETENTION_DAYS days.
Schedule::command('model:prune', ['--model' => [ActivityLog::class]])->dailyAt('03:00');
