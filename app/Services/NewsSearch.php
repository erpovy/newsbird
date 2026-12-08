<?php

namespace App\Services;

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
 * Two channels are used: Google News search (filtered to whitelisted domains)
 * for breadth, and the sources' own RSS feeds for items Google misses.
 */
class NewsSearch
{
    public const GOOGLE_NEWS_URL = 'https://news.google.com/rss/search';

    private const FEED_CACHE_SECONDS = 600;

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
     * Google News returns at most 100 items per query, so a date range is split into windows queried in parallel.
     *
     * @param  Collection<int, Source>  $sources
     * @return Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    private function searchGoogleNews(string $query, CarbonInterface $since, ?CarbonInterface $until, Collection $sources): Collection
    {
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
        ));

        $items = collect();

        foreach ($responses as $index => $response) {
            if (! $response instanceof Response || $response->failed()) {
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
