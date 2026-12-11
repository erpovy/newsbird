<?php

namespace App\Jobs;

use App\Models\FeedItem;
use App\Models\Tracker;
use App\Notifications\NewArticlesFound;
use App\Services\NewsSearch;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

class RunTracker implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * Minimum look-back window; overlap is harmless because articles are de-duplicated per tracker.
     */
    private const MIN_LOOKBACK_HOURS = 24;

    /**
     * A tracker's first run looks further back so a new tracker starts with recent coverage, not an empty list.
     */
    private const FIRST_RUN_LOOKBACK_HOURS = 24 * 7;

    public int $tries = 2;

    public int $timeout = 120;

    /**
     * Release the unique lock even if a worker is killed mid-job; otherwise the tracker would never be queued again.
     */
    public int $uniqueFor = 600;

    /**
     * Create a new job instance.
     */
    public function __construct(public Tracker $tracker) {}

    /**
     * The unique ID of the job.
     */
    public function uniqueId(): string
    {
        return (string) $this->tracker->id;
    }

    /**
     * Execute the job.
     */
    public function handle(NewsSearch $search): void
    {
        $tracker = $this->tracker;
        $isFirstRun = $tracker->last_run_at === null;
        $lookbackHours = $isFirstRun
            ? self::FIRST_RUN_LOOKBACK_HOURS
            : max(self::MIN_LOOKBACK_HOURS, $tracker->interval_hours->value * 2);
        $since = now()->subHours($lookbackHours);

        // The first run also asks Bing, so a new tracker starts with news our feeds and sitemaps miss (DHA, İHA).
        $found = $search->search($tracker->query, $since, includeBing: $isFirstRun);

        $known = $tracker->articles()
            ->whereIn('url_hash', $found->map(fn (array $item): string => sha1($item['url'])))
            ->pluck('url_hash')
            ->all();

        $candidates = $found->reject(fn (array $item): bool => in_array(sha1($item['url']), $known, true));
        $unreadBefore = $this->unreadPages($candidates);

        $newArticles = $search->withDetails($candidates)
            // The article page may show an older date than the sitemap did.
            ->filter(fn (array $item): bool => $item['published_at']->greaterThanOrEqualTo($since))
            ->map(fn (array $item) => $tracker->articles()->create([
                ...$item,
                'url_hash' => sha1($item['url']),
            ]));

        $unreadAfter = $this->unreadPages($candidates);

        if ($unreadAfter > 0 && $unreadAfter < $unreadBefore) {
            // One run reads only so many pages; run again in a minute over the same window instead of leaving the rest past it.
            $tracker->update(['next_run_at' => now()]);
        } else {
            $tracker->update(['last_run_at' => now()]);
        }

        if ($newArticles->isNotEmpty()) {
            Notification::send($tracker->recipients, new NewArticlesFound($tracker, $newArticles->values()));
        }
    }

    /**
     * How many of these results still wait for their article page to be read.
     *
     * @param  Collection<int, array{url: string}>  $results
     */
    private function unreadPages(Collection $results): int
    {
        return FeedItem::query()
            ->whereIn('url_hash', $results->map(fn (array $item): string => sha1($item['url'])))
            ->where('needs_details', true)
            ->count();
    }
}
