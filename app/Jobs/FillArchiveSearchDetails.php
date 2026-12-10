<?php

namespace App\Jobs;

use App\Models\ArchiveSearch;
use App\Models\FeedItem;
use App\Services\SitemapArchive;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A search reads real titles and dates only for its newest sitemap results; this reads the rest in the
 * background and rewrites the saved search, so reopening it shows every article's real title.
 * A large search is read over several runs: each run queues the next while pages are left.
 * The unique lock ends when a run starts, so a run can queue the next one.
 */
class FillArchiveSearchDetails implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    /**
     * Article pages read per run, so one run stays well inside the job timeout.
     */
    public const PAGES_PER_RUN = 300;

    private const PAGES_PER_BATCH = 40;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public bool $deleteWhenMissingModels = true;

    /**
     * Create a new job instance.
     */
    public function __construct(public ArchiveSearch $archiveSearch) {}

    /**
     * The unique ID of the job.
     */
    public function uniqueId(): string
    {
        return (string) $this->archiveSearch->id;
    }

    /**
     * Execute the job.
     */
    public function handle(SitemapArchive $archive): void
    {
        $results = $this->archiveSearch->results;
        $hashes = array_map(fn (array $result): string => sha1($result['url']), $results);
        $unread = fn () => FeedItem::query()->whereIn('url_hash', $hashes)->where('needs_details', true);
        $unreadBefore = $unread()->count();

        $unread()
            ->limit(self::PAGES_PER_RUN)
            ->get()
            ->chunk(self::PAGES_PER_BATCH)
            ->each(fn ($batch) => $archive->fillDetails($batch->values()));

        $items = FeedItem::query()->whereIn('url_hash', $hashes)->get()->keyBy('url_hash');
        $from = $this->archiveSearch->from_date->startOfDay();
        $to = $this->archiveSearch->to_date->endOfDay();

        $updated = collect($results)
            ->map(function (array $result) use ($items): array {
                $item = $items[sha1($result['url'])] ?? null;

                return $item === null ? $result : [
                    ...$result,
                    'title' => $item->title,
                    'published_at' => $item->published_at->toIso8601String(),
                ];
            })
            // A sitemap date may have been an estimate; the page's real date can fall outside the searched range.
            ->filter(fn (array $result): bool => CarbonImmutable::parse($result['published_at'])->between($from, $to))
            ->sortByDesc('published_at')
            ->values()
            ->all();

        $this->archiveSearch->update(['results' => $updated]);

        $unreadAfter = $unread()->count();

        // Stops when a run read no page (the sites were unreachable), so it never loops on failures.
        if ($unreadAfter > 0 && $unreadAfter < $unreadBefore) {
            self::dispatch($this->archiveSearch);
        }
    }
}
