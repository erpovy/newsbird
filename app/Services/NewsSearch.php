<?php

namespace App\Services;

use App\Models\FeedItem;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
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
 * Two channels are used: our own index of the sources' RSS feeds (filled by feeds:ingest),
 * and Google News search (filtered to whitelisted domains) for older articles and sources without a feed.
 */
class NewsSearch
{
    public const GOOGLE_NEWS_URL = 'https://news.google.com/rss/search';

    private const FEED_CONCURRENCY = 8;

    private const GOOGLE_CONCURRENCY = 4;

    /**
     * Google answers 429/503 when it rate-limits the server; it is left alone this long afterwards.
     */
    private const GOOGLE_COOLDOWN_SECONDS = 1800;

    private const GOOGLE_COOLDOWN_KEY = 'google-news:cooldown';

    private const MAX_INDEX_RESULTS = 2000;

    private const MAX_SEARCH_TEXT_LENGTH = 2000;

    private const HTTP_TIMEOUT_SECONDS = 15;

    private const ARCHIVE_WINDOW_DAYS = 7;

    private const MAX_ARCHIVE_WINDOWS = 26;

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
        $fromIndex = $this->searchIndex($query, $since, $until, $sources);

        return $fromIndex->concat($fromGoogle)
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
     * Google News returns at most 100 items per query, so a date range is split into windows queried in parallel.
     *
     * @param  Collection<int, Source>  $sources
     * @return Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    private function searchGoogleNews(string $query, CarbonInterface $since, ?CarbonInterface $until, Collection $sources): Collection
    {
        if (Cache::has(self::GOOGLE_COOLDOWN_KEY)) {
            return collect();
        }

        $requests = [];

        foreach ($this->googleVariants($query) as [$variant, $titleQuery]) {
            foreach ($this->googleQueries($variant, $since, $until) as $googleQuery) {
                $requests[] = ['q' => $googleQuery, 'titleQuery' => $titleQuery];
            }
        }

        $responses = Http::pool(fn (Pool $pool): array => array_map(
            fn (array $request) => $this->withClientDefaults($pool->timeout(self::HTTP_TIMEOUT_SECONDS))
                ->get(self::GOOGLE_NEWS_URL, ['q' => $request['q'], 'hl' => 'tr', 'gl' => 'TR', 'ceid' => 'TR:tr']),
            $requests,
        ), concurrency: self::GOOGLE_CONCURRENCY);

        $items = collect();

        foreach ($responses as $index => $response) {
            if (! $response instanceof Response || $response->failed()) {
                if ($response instanceof Response && in_array($response->status(), [429, 503], true)) {
                    Cache::put(self::GOOGLE_COOLDOWN_KEY, true, self::GOOGLE_COOLDOWN_SECONDS);
                }

                Log::warning('News feed request failed', [
                    'url' => self::GOOGLE_NEWS_URL,
                    'status' => $response instanceof Response ? $response->status() : null,
                    'error' => $response instanceof Throwable ? $response->getMessage() : null,
                ]);

                continue;
            }

            $xml = $this->parseXml($response->body(), self::GOOGLE_NEWS_URL);

            if ($xml !== null) {
                $items = $items->concat($this->googleItems($xml, $sources, $requests[$index]['titleQuery']));
            }
        }

        return $items;
    }

    /**
     * Google honours quoted phrases but loosens plain words (any one word, related words), so plain-word
     * results must show the query in their title. A multi-word query is also sent as a phrase, which finds
     * articles that name it only in the body ("Recep Tayyip Erdoğan" in a story titled "Erdoğan ...").
     *
     * @return list<array{0: string, 1: ?string}> Google query and the query its result titles must match (null: trust Google)
     */
    private function googleVariants(string $query): array
    {
        if (str_contains($query, '"')) {
            return [[$query, null]];
        }

        if (count(self::terms($query)) > 1) {
            return [['"'.$query.'"', null], [$query, $query]];
        }

        return [[$query, $query]];
    }

    /**
     * @param  Collection<int, Source>  $sources
     * @return list<array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    private function googleItems(SimpleXMLElement $xml, Collection $sources, ?string $titleQuery): array
    {
        $items = [];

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

                if ($titleQuery === null || self::matches($titleQuery, $parsed['title'])) {
                    $items[] = $parsed;
                }
            }
        }

        return $items;
    }

    /**
     * Google News queries with a date operator: one relative window, or padded absolute windows
     * covering the range (results are filtered exactly afterwards).
     *
     * @return list<string>
     */
    private function googleQueries(string $query, CarbonInterface $since, ?CarbonInterface $until): array
    {
        if ($until === null) {
            return [$query.' when:'.max(1, (int) ceil($since->diffInHours(now()) / 24)).'d'];
        }

        $from = CarbonImmutable::instance($since)->startOfDay();
        $to = CarbonImmutable::instance($until)->startOfDay();
        // shortcut: very long ranges get wider windows to cap requests, so they can still miss items on busy topics.
        $windowDays = max(self::ARCHIVE_WINDOW_DAYS, (int) ceil(((int) $from->diffInDays($to) + 1) / self::MAX_ARCHIVE_WINDOWS));
        $queries = [];

        for ($start = $from; $start->lessThanOrEqualTo($to); $start = $start->addDays($windowDays)) {
            $end = $start->addDays($windowDays - 1);
            $end = $end->greaterThan($to) ? $to : $end;
            $queries[] = $query.' after:'.$start->subDay()->format('Y-m-d').' before:'.$end->addDay()->format('Y-m-d');
        }

        return $queries;
    }

    /**
     * Read every active source feed and store articles not seen before. Returns how many were added.
     */
    public function ingestFeeds(): int
    {
        $sources = Source::active()->whereNotNull('feed_url')->get()->values();

        $responses = Http::pool(fn (Pool $pool): array => $sources->map(
            fn (Source $source) => $this->withClientDefaults($pool->timeout(self::HTTP_TIMEOUT_SECONDS))->get((string) $source->feed_url),
        )->all(), concurrency: self::FEED_CONCURRENCY);

        $added = 0;

        foreach ($sources as $index => $source) {
            $response = $responses[$index] ?? null;

            if (! $response instanceof Response || $response->failed()) {
                Log::warning('News feed request failed', [
                    'url' => $source->feed_url,
                    'status' => $response instanceof Response ? $response->status() : null,
                    'error' => $response instanceof Throwable ? $response->getMessage() : null,
                ]);
                $source->markFeedFailed(match (true) {
                    $response instanceof Response => 'HTTP '.$response->status(),
                    $response instanceof Throwable => $response->getMessage(),
                    default => 'Yanıt alınamadı',
                });

                continue;
            }

            $xml = $this->parseXml($response->body(), (string) $source->feed_url);

            if ($xml === null) {
                $source->markFeedFailed('Geçersiz XML');

                continue;
            }

            $rows = $this->feedRows($xml, $source);

            if ($rows === []) {
                $source->markFeedFailed('Feed\'de haber yok');

                continue;
            }

            $added += FeedItem::insertOrIgnore($rows);
            $source->markFeedOk();
        }

        return $added;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function feedRows(SimpleXMLElement $xml, Source $source): array
    {
        $entries = isset($xml->channel) ? $xml->channel->item : $xml->entry;
        $rows = [];

        foreach ($entries ?? [] as $entry) {
            $parsed = $this->parseItem($entry, $source->name);

            if ($parsed === null) {
                continue;
            }

            $summary = (string) ($entry->description ?? $entry->summary ?? '');

            $rows[] = [
                'source_id' => $source->id,
                'title' => $parsed['title'],
                'url' => $parsed['url'],
                'url_hash' => sha1($parsed['url']),
                'search_text' => ' '.Str::limit(self::normalize($parsed['title'].' '.$summary), self::MAX_SEARCH_TEXT_LENGTH, '').' ',
                'published_at' => $parsed['published_at'],
                'created_at' => now(),
            ];
        }

        return $rows;
    }

    /**
     * Search our feed index: every term and phrase must start a word in the title or summary, diacritic-insensitive.
     * shortcut: LIKE scans every row in the date range; move to a FULLTEXT index once the table holds millions of rows.
     *
     * @param  Collection<int, Source>  $sources
     * @return Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    private function searchIndex(string $query, CarbonInterface $since, ?CarbonInterface $until, Collection $sources): Collection
    {
        $terms = self::terms($query);

        if ($terms === []) {
            return collect();
        }

        $names = $sources->pluck('name', 'id');

        return FeedItem::query()
            ->whereIn('source_id', $names->keys())
            ->where('published_at', '>=', $since)
            ->when($until !== null, fn ($q) => $q->where('published_at', '<=', $until))
            ->where(function ($q) use ($terms): void {
                foreach ($terms as $term) {
                    $q->where('search_text', 'like', '% '.$term.'%');
                }
            })
            ->latest('published_at')
            ->limit(self::MAX_INDEX_RESULTS)
            ->get()
            ->map(fn (FeedItem $item): array => [
                'title' => $item->title,
                'url' => $item->url,
                'source_name' => $names[$item->source_id],
                'published_at' => $item->published_at,
            ]);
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
    private function fetchBody(string $url, array $query = []): ?string
    {
        try {
            $response = $this->withClientDefaults(Http::timeout(self::HTTP_TIMEOUT_SECONDS))->get($url, $query);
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

    private function withClientDefaults(PendingRequest $request): PendingRequest
    {
        return $request
            ->withUserAgent('Mozilla/5.0 (compatible; NewsBird/1.0)')
            ->accept('application/rss+xml, application/atom+xml, application/xml;q=0.9, text/xml;q=0.9, */*;q=0.8');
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
