<?php

namespace App\Services;

use App\Models\FeedItem;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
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
 * Results come from our own index of the sources' RSS feeds (feeds:ingest) and sitemaps (archive:crawl). Date-range (archive)
 * searches also ask Bing News, filtered to whitelisted domains, for articles our index never saw.
 */
class NewsSearch
{
    public function __construct(private SitemapArchive $archive) {}

    public const USER_AGENT = 'Mozilla/5.0 (compatible; NewsBird/1.0)';

    private const FEED_CONCURRENCY = 8;

    /**
     * Index results per search, newest first; an archive search that reaches it is saved as cut.
     */
    public const MAX_INDEX_RESULTS = 2000;

    private const MAX_SEARCH_TEXT_LENGTH = 2000;

    private const HTTP_TIMEOUT_SECONDS = 15;

    private const FUTURE_DATE_TOLERANCE_MINUTES = 10;

    /**
     * Sitemap results whose article page is read per search, newest first; the rest keep their URL-based title.
     */
    private const DETAILS_PER_SEARCH = 20;

    /**
     * Article pages read per tracker run before its new results are stored; 8 at a time with an 8s timeout stays under the job's 120s.
     */
    private const DETAILS_PER_TRACKER_RUN = 80;

    /**
     * InnoDB's default FULLTEXT stopword list.
     */
    private const FULLTEXT_STOPWORDS = ['about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    public const BING_NEWS_URL = 'https://www.bing.com/news/search';

    /**
     * Bing answers 429/503 when it rate-limits the server; it is left alone this long afterwards.
     */
    private const BING_COOLDOWN_SECONDS = 1800;

    private const BING_COOLDOWN_KEY = 'bing-news:cooldown';

    /**
     * @return Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    public function search(string $query, CarbonInterface $since, ?CarbonInterface $until = null, bool $includeBing = false): Collection
    {
        $sources = Source::active()->get();

        if ($sources->isEmpty()) {
            return collect();
        }

        // Trackers run hourly, so only archive searches and a tracker's first run go to Bing to stay under its rate limit.
        $fromBing = $until !== null || $includeBing ? $this->searchBingNews($query, $sources) : collect();

        $fromIndex = $this->searchIndex($query, $since, $until, $sources);

        // A full index list stops at a date; older Bing results would look like the only news before it.
        if ($fromIndex->count() >= self::MAX_INDEX_RESULTS) {
            $oldest = $fromIndex->min('published_at');
            $fromBing = $fromBing->filter(fn (array $item): bool => $item['published_at']->greaterThanOrEqualTo($oldest));
        }

        return $fromIndex
            ->concat($fromBing)
            ->filter(fn (array $item): bool => $item['published_at']->greaterThanOrEqualTo($since)
                && ($until === null || $item['published_at']->lessThanOrEqualTo($until)))
            ->unique('url')
            ->sortByDesc(fn (array $item): int => $item['published_at']->getTimestamp())
            ->values();
    }

    /**
     * Sitemap results get their real title and date from the article page before they are stored for good
     * (tracker articles and e-mails). Results whose page could not be read yet are left out for the next run.
     *
     * @param  Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonInterface}>  $results
     * @return Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonInterface}>
     */
    public function withDetails(Collection $results): Collection
    {
        $unread = FeedItem::query()
            ->whereIn('url_hash', $results->map(fn (array $result): string => sha1($result['url'])))
            ->where('needs_details', true)
            ->latest('published_at')
            ->get()
            ->keyBy('url_hash');

        // RunTracker runs again a minute later when pages are left for the next run.
        $this->archive->fillDetails($unread->take(self::DETAILS_PER_TRACKER_RUN));

        return $results
            ->map(function (array $result) use ($unread): ?array {
                $item = $unread->get(sha1($result['url']));

                if ($item === null) {
                    return $result;
                }

                return $item->needs_details ? null : [...$result, 'title' => $item->title, 'published_at' => $item->published_at];
            })
            ->filter()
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

    /**
     * Text stored in feed_items.search_text: normalised words padded with spaces so LIKE '% term%' finds word starts.
     */
    public static function indexText(string $text): string
    {
        return ' '.Str::limit(self::normalize($text), self::MAX_SEARCH_TEXT_LENGTH, '').' ';
    }

    private static function normalize(string $text): string
    {
        $text = Str::lower(Str::ascii(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5)));

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    /**
     * Ask Bing News for the query and keep items from whitelisted sources.
     * Bing loosens plain words, so unquoted queries must appear in the item's title or snippet.
     *
     * @param  Collection<int, Source>  $sources
     * @return Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    private function searchBingNews(string $query, Collection $sources): Collection
    {
        if (Cache::has(self::BING_COOLDOWN_KEY)) {
            return collect();
        }

        try {
            $response = $this->withClientDefaults(Http::timeout(self::HTTP_TIMEOUT_SECONDS))
                ->get(self::BING_NEWS_URL, ['q' => $query, 'format' => 'rss', 'setlang' => 'tr', 'cc' => 'TR', 'count' => 100]);
        } catch (Throwable $e) {
            Log::warning('News feed request errored', ['url' => self::BING_NEWS_URL, 'error' => $e->getMessage()]);

            return collect();
        }

        if ($response->failed()) {
            if (in_array($response->status(), [429, 503], true)) {
                Cache::put(self::BING_COOLDOWN_KEY, true, self::BING_COOLDOWN_SECONDS);
            }

            Log::warning('News feed request failed', ['url' => self::BING_NEWS_URL, 'status' => $response->status()]);

            return collect();
        }

        $xml = $this->parseXml($response->body(), self::BING_NEWS_URL);
        $mustMatch = ! str_contains($query, '"');
        $items = collect();

        foreach ($xml?->channel->item ?? [] as $item) {
            $url = self::unwrapBingLink(trim((string) $item->link));
            $source = $sources->first(fn (Source $s): bool => $s->ownsUrl($url));

            if ($source === null || ($mustMatch && ! self::matches($query, $item->title.' '.$item->description))) {
                continue;
            }

            $parsed = $this->parseItem($item, $source);

            if ($parsed !== null) {
                $items->push([...$parsed, 'url' => $url]);
            }
        }

        return $items;
    }

    /**
     * Bing RSS links go through its click tracker; the article URL is in the "url" parameter.
     */
    private static function unwrapBingLink(string $link): string
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $params);

        return is_string($params['url'] ?? null) ? $params['url'] : $link;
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
            $parsed = $this->parseItem($entry, $source);

            if ($parsed === null) {
                continue;
            }

            $summary = (string) ($entry->description ?? $entry->summary ?? '');

            $rows[] = [
                'source_id' => $source->id,
                'title' => $parsed['title'],
                'url' => $parsed['url'],
                'url_hash' => sha1($parsed['url']),
                'search_text' => self::indexText($parsed['title'].' '.$summary),
                'published_at' => $parsed['published_at'],
                'created_at' => now(),
            ];
        }

        return $rows;
    }

    /**
     * Search our index: every term and phrase must start a word in the title or summary, diacritic-insensitive.
     * On MySQL a FULLTEXT match narrows the millions of sitemap rows first; LIKE then checks words and phrases exactly.
     * Sitemap entries among the newest results get their real title and date from the article page.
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
        $fullText = self::fullTextQuery($terms);

        $items = FeedItem::query()
            ->whereIn('source_id', $names->keys())
            ->where('published_at', '>=', $since)
            ->when($until !== null, fn ($q) => $q->where('published_at', '<=', $until))
            // Trackers look for news of the last hours; an estimated date may put an old article there.
            ->when($until === null, fn ($q) => $q->where('date_is_estimate', false))
            ->when($fullText !== '' && FeedItem::query()->getConnection()->getDriverName() === 'mysql',
                fn ($q) => $q->whereFullText('search_text', $fullText, ['mode' => 'boolean']))
            ->where(function ($q) use ($terms): void {
                foreach ($terms as $term) {
                    $q->where('search_text', 'like', '% '.$term.'%');
                }
            })
            ->latest('published_at')
            ->limit(self::MAX_INDEX_RESULTS)
            ->get();

        $this->archive->fillDetails($items->take(self::DETAILS_PER_SEARCH));

        return $items->map(fn (FeedItem $item): array => [
            'title' => $item->title,
            'url' => $item->url,
            'source_name' => $names[$item->source_id],
            'published_at' => $item->published_at,
        ]);
    }

    /**
     * Boolean-mode query requiring every indexable word as a prefix: "+halil* +ibrahim* +asgin*".
     * InnoDB skips words under 3 letters and its stopwords, so those are left to the LIKE check.
     *
     * @param  list<string>  $terms
     */
    private static function fullTextQuery(array $terms): string
    {
        $words = collect($terms)
            ->flatMap(fn (string $term): array => explode(' ', $term))
            ->filter(fn (string $word): bool => strlen($word) >= 3 && ! in_array($word, self::FULLTEXT_STOPWORDS, true))
            ->unique();

        return $words->map(fn (string $word): string => '+'.$word.'*')->implode(' ');
    }

    /**
     * Normalise an RSS <item> or Atom <entry>.
     *
     * @return array{title: string, url: string, source_name: string, published_at: CarbonImmutable}|null
     */
    private function parseItem(SimpleXMLElement $item, Source $source): ?array
    {
        $title = trim(html_entity_decode((string) $item->title, ENT_QUOTES | ENT_HTML5));
        $url = trim((string) $item->link) ?: trim((string) ($item->link['href'] ?? ''));
        $date = (string) ($item->pubDate ?? $item->published ?? $item->updated ?? '');

        if ($title === '' || ! Str::startsWith($url, ['http://', 'https://']) || $date === '') {
            return null;
        }

        try {
            // Convert to app timezone: Eloquent stores the wall-clock time as-is.
            $publishedAt = self::feedDate($date)->setTimezone(config('app.timezone'));

            // Some feeds (CNN Türk) label local Istanbul time as GMT; a future date means its wall clock is local.
            if ($publishedAt->greaterThan(now()->addMinutes(self::FUTURE_DATE_TOLERANCE_MINUTES))) {
                $publishedAt = CarbonImmutable::parse($publishedAt->utc()->format('Y-m-d H:i:s'), config('app.timezone'));
            }
        } catch (Throwable) {
            return null;
        }

        return [
            'title' => Str::limit(SitemapArchive::cleanTitle($title, $source), 490),
            'url' => $url,
            'source_name' => $source->name,
            'published_at' => $publishedAt,
        ];
    }

    /**
     * A feed date in English, or in Turkish as TCMB writes it ("10 Ara 2026 14:00:00").
     */
    private static function feedDate(string $date): CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($date);
        } catch (InvalidFormatException) {
            return CarbonImmutable::parseFromLocale($date, 'tr');
        }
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
            ->withUserAgent(self::USER_AGENT)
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
