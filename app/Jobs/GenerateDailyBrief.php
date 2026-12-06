<?php

namespace App\Jobs;

use App\Models\Tracker;
use App\Services\DailyBriefing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateDailyBrief implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    /**
     * Create a new job instance.
     */
    public function __construct(public Tracker $tracker) {}

    /**
     * Execute the job. A failed summary keeps the previous brief instead of blanking it.
     */
    public function handle(DailyBriefing $briefing): void
    {
        $articles = $this->tracker->articles()
            ->where('created_at', '>=', now()->subDay())
            ->latest('published_at')
            ->get();

        $summary = $briefing->summarize($this->tracker, $articles);

        if ($summary !== null) {
            $this->tracker->update(['daily_brief' => $summary, 'daily_brief_at' => now()]);
        }
    }
}
