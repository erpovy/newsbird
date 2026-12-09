<?php

namespace App\Console\Commands;

use App\Models\FeedItem;
use App\Services\SitemapArchive;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;

#[Signature('archive:fill-dates {--pages=40 : Most article pages read in this run}')]
#[Description('Read the article pages of sitemap entries whose date is only an estimate, to store their real date and title')]
class FillArchiveDates extends Command
{
    /**
     * Where the next run continues, so pages that keep failing don't block the rest; it wraps around at the end.
     */
    private const CURSOR_KEY = 'archive:fill-dates:after-id';

    /**
     * Execute the console command.
     */
    public function handle(SitemapArchive $archive): int
    {
        $afterId = (int) Cache::get(self::CURSOR_KEY, 0);
        $items = $this->estimates($afterId);

        if ($items->isEmpty() && $afterId > 0) {
            $items = $this->estimates(0);
        }

        $archive->fillDetails($items);
        Cache::forever(self::CURSOR_KEY, (int) $items->max('id'));

        $this->info("{$items->count()} haber sayfası okundu.");

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, FeedItem>
     */
    private function estimates(int $afterId): Collection
    {
        return FeedItem::query()
            ->where('date_is_estimate', true)
            ->where('needs_details', true)
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('pages')))
            ->get();
    }
}
