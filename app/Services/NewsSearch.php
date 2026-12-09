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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * Searches trusted news sources for articles matching a query.
 *
 * Results come from our own index of the sources' RSS feeds (filled by feeds:ingest).
 */
class NewsSearch
{
    private const FEED_CONCURRENCY = 8;

    private const MAX_INDEX_RESULTS = 2000;

    private const MAX_SEARCH_TEXT_LENGTH = 2000;

    private const HTTP_TIMEOUT_SECONDS = 15;

    private const FUTURE_DATE_TOLERANCE_MINUTES = 10;

    /**
     * @return Collection<int, array{title: string, url: string, source_name: string, published_at: CarbonImmutable}>
     */
    public function search(string $query, CarbonInterface $since, ?CarbonInterface $until = null): Collection
    {
        $sources = Source::active()->get();

        if ($sources->isEmpty()) {
            return collect();
        }

        return $this->searchIndex($query, $since, $until, $sources)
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

            // Some feeds (CNN Türk) label local Istanbul time as GMT; a future date means its wall clock is local.
            if ($publishedAt->greaterThan(now()->addMinutes(self::FUTURE_DATE_TOLERANCE_MINUTES))) {
                $publishedAt = CarbonImmutable::parse($publishedAt->utc()->format('Y-m-d H:i:s'), config('app.timezone'));
            }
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
