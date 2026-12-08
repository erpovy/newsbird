<?php

namespace App\Services;

use App\Models\Source;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * Searches trusted news sources for articles matching a query.
 *
 * Two channels are used: Google News search (filtered to whitelisted domains)
 * for breadth, and the sources' own RSS feeds for items Google misses.
 */
class NewsSearch
{
    public const GOOGLE_NEWS_URL = 'https://news.google.com/rss/search';

    private const FEED_CACHE_SECONDS = 600;

    private const HTTP_TIMEOUT_SECONDS = 15;

    /**
     * @return Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    public function search(string $query, CarbonInterface $since, ?CarbonInterface $until = null): Collection
    {
        $sources = Source::active()->get();

        if ($sources->isEmpty()) {
            return collect();
        }

        $fromGoogle = $this->searchGoogleNews($query, $since, $until, $sources);
        $fromFeeds = $sources->whereNotNull('feed_url')
            ->flatMap(fn (Source $source): array => $this->searchFeed($source, $query));

        return $fromGoogle->concat($fromFeeds)
            ->filter(fn (array $item): bool => $item['published_at']->greaterThanOrEqualTo($since)
                && ($until === null || $item['published_at']->lessThanOrEqualTo($until)))
            ->unique('url')
            ->sortByDesc(fn (array $item): int => $item['published_at']->getTimestamp())
            ->values();
    }

    /**
     * Whether the text contains every term and "quoted phrase" of the query.
     * Matching is case- and Turkish-diacritic-insensitive.
     */
    public static function matches(string $query, string $text): bool
    {
        $terms = self::terms($query);

        if ($terms === []) {
            return false;
        }

        $haystack = ' '.self::normalize($text).' ';

        foreach ($terms as $term) {
            if (! str_contains($haystack, $term)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private static function terms(string $query): array
    {
        preg_match_all('/"([^"]+)"|(\S+)/u', $query, $matches, PREG_SET_ORDER);

        $terms = array_map(
            fn (array $match): string => self::normalize($match[1] !== '' ? $match[1] : $match[2]),
            $matches,
        );

        return array_values(array_filter($terms, fn (string $term): bool => $term !== ''));
    }

    private static function normalize(string $text): string
    {
        $text = Str::lower(Str::ascii(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    /**
     * @param  Collection<int, Source>  $sources
     * @return Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    private function searchGoogleNews(string $query, CarbonInterface $since, ?CarbonInterface $until, Collection $sources): Collection
    {
        $xml = $this->fetchXml(self::GOOGLE_NEWS_URL, [
            'q' => $query.' '.$this->googleDateFilter($since, $until),
            'hl' => 'tr',
            'gl' => 'TR',
            'ceid' => 'TR:tr',
        ]);

        if ($xml === null) {
            return collect();
        }

        $items = collect();

        foreach ($xml->channel->item ?? [] as $item) {
            $sourceUrl = (string) ($item->source['url'] ?? '');
            $source = $sources->first(fn (Source $s): bool => $sourceUrl !== '' && $s->ownsUrl($sourceUrl));

            if ($source === null) {
                continue;
            }

            $sourceName = trim((string) $item->source) ?: $source->name;
            $parsed = $this->parseItem($item, $sourceName);

            if ($parsed !== null) {
                $parsed['title'] = Str::of($parsed['title'])->replaceEnd(' - '.$sourceName, '')->toString();
                $items->push($parsed);
            }
        }

        return $items;
    }

    /**
     * Google News date operator: a relative window, or a padded absolute range (results are filtered exactly afterwards).
     */
    private function googleDateFilter(CarbonInterface $since, ?CarbonInterface $until): string
    {
        if ($until === null) {
            return 'when:'.max(1, (int) ceil($since->diffInHours(now()) / 24)).'d';
        }

        return 'after:'.$since->copy()->subDay()->format('Y-m-d').' before:'.$until->copy()->addDay()->format('Y-m-d');
    }

    /**
     * @return list<array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    private function searchFeed(Source $source, string $query): array
    {
        // Cache the raw body (a plain string) so many trackers share one download per feed.
        $body = Cache::remember(
            'feed:'.sha1((string) $source->feed_url),
            self::FEED_CACHE_SECONDS,
            fn (): string => $this->fetchBody((string) $source->feed_url) ?? '',
        );

        $xml = $this->parseXml($body, (string) $source->feed_url);

        if ($xml === null) {
            return [];
        }

        $entries = isset($xml->channel) ? $xml->channel->item : $xml->entry;
        $items = [];

        foreach ($entries ?? [] as $entry) {
            $summary = (string) ($entry->description ?? $entry->summary ?? '');

            if (! self::matches($query, $entry->title.' '.$summary)) {
                continue;
            }

            $parsed = $this->parseItem($entry, $source->name);

            if ($parsed !== null) {
                $items[] = $parsed;
            }
        }

        return $items;
    }

    /**
     * Normalise an RSS <item> or Atom <entry>.
     *
     * @return array{title: string, url: string, source_name: string, published_at: CarbonImmutable}|null
     */
    private function parseItem(SimpleXMLElement $item, string $sourceName): ?array
    {
        $title = trim(html_entity_decode((string) $item->title, ENT_QUOTES | ENT_HTML5));
        $url = trim((string) $item->link) ?: trim((string) ($item->link['href'] ?? ''));
        $date = (string) ($item->pubDate ?? $item->published ?? $item->updated ?? '');

        if ($title === '' || ! Str::startsWith($url, ['http://', 'https://']) || $date === '') {
            return null;
        }

        try {
            // Convert to app timezone: Eloquent stores the wall-clock time as-is.
            $publishedAt = CarbonImmutable::parse($date)->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return null;
        }

        return [
            'title' => Str::limit($title, 490),
            'url' => $url,
            'source_name' => $sourceName,
            'published_at' => $publishedAt,
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    private function fetchXml(string $url, array $query = []): ?SimpleXMLElement
    {
        $body = $this->fetchBody($url, $query);

        return $body === null ? null : $this->parseXml($body, $url);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function fetchBody(string $url, array $query = []): ?string
    {
        try {
            $response = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                ->withUserAgent('Mozilla/5.0 (compatible; NewsBird/1.0)')
                ->accept('application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.9, */*;q=0.8')
                ->get($url, $query);
        } catch (Throwable $e) {
            Log::warning('News feed request errored', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }

        if ($response->failed()) {
            Log::warning('News feed request failed', ['url' => $url, 'status' => $response->status()]);

            return null;
        }

        return $response->body();
    }

    private function parseXml(string $body, string $url): ?SimpleXMLElement
    {
        if (trim($body) === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            Log::warning('News feed returned invalid XML', ['url' => $url]);

            return null;
        }

        return $xml;
    }
}
