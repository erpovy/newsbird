<?php

namespace App\Models;

use Database\Factories\SourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[Fillable(['name', 'domain', 'feed_url', 'sitemap_url', 'listing_url', 'listing_pattern', 'crawl_sitemaps', 'is_active'])]
class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'crawl_sitemaps' => 'boolean',
            'feed_ok_at' => 'datetime',
            'feed_failures' => 'integer',
        ];
    }

    /**
     * Whether the last feed fetch worked. Sources without a feed count as healthy.
     */
    public function isFeedHealthy(): bool
    {
        return $this->feed_failures === 0;
    }

    /**
     * Record a fetch that returned at least one article.
     */
    public function markFeedOk(): void
    {
        $this->forceFill(['feed_ok_at' => now(), 'feed_failures' => 0, 'feed_error' => null])->save();
    }

    /**
     * Record a failed fetch; consecutive failures add up until the next success.
     */
    public function markFeedFailed(string $error): void
    {
        $this->forceFill(['feed_failures' => $this->feed_failures + 1, 'feed_error' => Str::limit($error, 250)])->save();
    }

    /**
     * @return HasMany<SitemapFile, $this>
     */
    public function sitemapFiles(): HasMany
    {
        return $this->hasMany(SitemapFile::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * A domain lowercased and without a leading "www.".
     */
    public static function bareDomain(string $domain): string
    {
        return (string) preg_replace('/^www\./', '', strtolower(trim($domain)));
    }

    /**
     * Whether the given URL belongs to this source's domain or one of its subdomains.
     */
    public function ownsUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $domain = self::bareDomain($this->domain);

        return $host === $domain || str_ends_with($host, '.'.$domain);
    }
}
