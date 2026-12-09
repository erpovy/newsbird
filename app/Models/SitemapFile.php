<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sitemap of a source (an index of sitemaps or a list of article URLs), tracked so crawling can resume.
 *
 * @property CarbonImmutable|null $period Month the file covers, read from its URL (null: undated, e.g. "latest news").
 */
#[Fillable(['source_id', 'url', 'url_hash', 'depth', 'is_index', 'period', 'lastmod'])]
class SitemapFile extends Model
{
    /**
     * Failed fetches in a row after which a file waits a day before the next try.
     */
    public const MAX_FAILURES = 3;

    /**
     * Indexes, root files and the current month change daily, so they are read again after this long.
     */
    public const REFRESH_HOURS = 24;

    /**
     * Deeper undated files (paged archives like story-sitemap/955) rarely change; without a lastmod they are reread this often.
     */
    public const UNDATED_REFRESH_DAYS = 30;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_index' => 'boolean',
            'period' => 'immutable_date',
            'lastmod' => 'immutable_datetime',
            'crawled_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Source, $this>
     */
    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    /**
     * Files to (re)read: never crawled, changed since (lastmod), or still changing (indexes, roots, current month).
     *
     * @param  Builder<self>  $query
     */
    public function scopeDue(Builder $query): void
    {
        $staleBefore = now()->subHours(self::REFRESH_HOURS);

        // Files that keep failing rest for a day, then get another try.
        $query->where(fn (Builder $q) => $q->where('failures', '<', self::MAX_FAILURES)->orWhere('updated_at', '<', $staleBefore))
            ->where(fn (Builder $q) => $q->whereNull('crawled_at')
                ->orWhereColumn('lastmod', '>', 'crawled_at')
                ->orWhere(fn (Builder $q) => $q->where('crawled_at', '<', $staleBefore)
                    ->where(fn (Builder $q) => $q->where('is_index', true)
                        ->orWhere('depth', 0)
                        ->orWhere('period', '>=', now()->startOfMonth()->toDateString())))
                ->orWhere(fn (Builder $q) => $q->whereNull('period')
                    ->where('crawled_at', '<', now()->subDays(self::UNDATED_REFRESH_DAYS))));
    }
}
