<?php

namespace App\Console\Commands;

use App\Jobs\RunTracker;
use App\Models\Tracker;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

#[Signature('trackers:dispatch-due')]
#[Description('Queue a search job for every tracker whose next run time has come')]
class DispatchDueTrackers extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $count = 0;

        Tracker::query()
            ->due()
            ->whereHas('user', fn (Builder $query) => $query->whereNotNull('email_verified_at')->whereNull('suspended_at'))
            ->chunkById(100, function (Collection $trackers) use (&$count): void {
                foreach ($trackers as $tracker) {
                    // Reserve the next slot before queueing so a slow queue never double-dispatches.
                    $tracker->update(['next_run_at' => now()->addHours($tracker->interval_hours->value)]);
                    RunTracker::dispatch($tracker);
                    $count++;
                }
            });

        $this->info("{$count} görev kuyruğa alındı.");

        return self::SUCCESS;
    }
}
