<?php

namespace App\Services;

use App\Models\FeedItem;
use App\Models\Source;
use DOMDocument;
use DOMElement;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;
use ValueError;

/**
 * Reads the news list page of sources without a feed or news sitemap (government sites) and indexes its article links.
 * The page gives each link's title; the date is when the link was first seen, read every ten minutes.
 */
class ListingPages
{
    private const CONCURRENCY = 8;

    private const TIMEOUT_SECONDS = 15;

    /**
     * Shorter link texts are labels ("Haberler", "Devamı") or dates, not titles.
     */
    private const MIN_TITLE_LENGTH = 15;

    /**
     * Article pages read per source and run for the full title of a link the list page cuts short ("…").
     */
    private const TITLE_PAGES_PER_RUN = 40;

    private const DATE = '(?:\d{1,2}[.\/]\d{1,2}[.\/]\d{4}|\d{1,2}\s+(?:Ocak|Şubat|Mart|Nisan|Mayıs|Haziran|Temmuz|Ağustos|Eylül|Ekim|Kasım|Aralık)\s+\d{4})';

    /**
     * Read every active source's list page and store article links not seen before. Returns how many were added.
     */
    public function ingest(): int
    {
        $sources = Source::active()->whereNotNull('listing_url')->whereNotNull('listing_pattern')->get()->values();

        $responses = Http::pool(fn (Pool $pool): array => $sources->map(
            fn (Source $source) => $pool->withUserAgent(NewsSearch::USER_AGENT)->timeout(self::TIMEOUT_SECONDS)->get((string) $source->listing_url),
        )->all(), concurrency: self::CONCURRENCY);

        $added = 0;

        foreach ($sources as $index => $source) {
            $response = $responses[$index] ?? null;

            if (! $response instanceof Response || $response->failed()) {
                Log::warning('News list page request failed', ['url' => $source->listing_url]);
                $source->markFeedFailed(match (true) {
                    $response instanceof Response => 'HTTP '.$response->status(),
                    $response instanceof Throwable => $response->getMessage(),
                    default => 'Yanıt alınamadı',
                });

                continue;
            }

            $links = self::articleLinks(self::utf8Body($response), (string) $source->listing_url, (string) $source->listing_pattern);

            if ($links === []) {
                $source->markFeedFailed('Liste sayfasında haber yok');

                continue;
            }

            $known = FeedItem::whereIn('url_hash', array_map(sha1(...), array_keys($links)))->pluck('url')->all();
            $newLinks = $this->withFullTitles(array_diff_key($links, array_flip($known)));

            $added += FeedItem::insertOrIgnore($this->rows($newLinks, $source));
            $source->markFeedOk();
        }

        return $added;
    }

    /**
     * Article links of a list page with their titles, in page order.
     *
     * @return array<string, string> url => title
     */
    public static function articleLinks(string $html, string $pageUrl, string $pattern): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // As entities the text no longer depends on the charset the page's own meta tag announces.
        $document->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        $base = new Uri($pageUrl);
        $links = [];

        foreach ($document->getElementsByTagName('a') as $anchor) {
            $href = trim($anchor->getAttribute('href'));

            if ($href === '' || str_starts_with($href, 'javascript:')) {
                continue;
            }

            try {
                $url = (string) UriResolver::resolve($base, new Uri($href))->withFragment('');
            } catch (InvalidArgumentException) {
                // A broken link ("http://.") on the page.
                continue;
            }

            if (preg_match($pattern, $url) !== 1) {
                continue;
            }

            // The same article is often linked twice (picture and headline); the first link with a title wins.
            $links[$url] ??= self::linkTitle($anchor, $xpath);
        }

        return array_filter($links, fn (?string $title): bool => $title !== null);
    }

    /**
     * The title attribute, or the first text in the link that is long enough and not a date, without a date at either end.
     */
    private static function linkTitle(DOMElement $anchor, DOMXPath $xpath): ?string
    {
        $texts = [$anchor->getAttribute('title')];

        foreach ($xpath->query('.//text()', $anchor) ?: [] as $node) {
            $texts[] = $node->textContent;
        }

        foreach ($texts as $text) {
            $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5)));
            // A date standing apart at either end is the list's date, not part of the title ("Ziyareti, 7-8 Aralık 2026" keeps it).
            $text = (string) preg_replace(['/^'.self::DATE.'\s+/u', '/\s+'.self::DATE.'$/u'], '', $text);
            $text = trim($text, " \t,;:–—-•·");

            if (mb_strlen($text) >= self::MIN_TITLE_LENGTH) {
                return $text;
            }
        }

        return null;
    }

    /**
     * Titles the list page cuts short get the full title from the article page: its h1 or title tag, whichever starts like it.
     *
     * @param  array<string, string>  $links
     * @return array<string, string>
     */
    private function withFullTitles(array $links): array
    {
        // shortcut: past TITLE_PAGES_PER_RUN a link keeps its cut title; read the rest in a queued job if a site lists more.
        $cut = array_slice(array_filter($links, fn (string $title): bool => preg_match('/(?:…|\.\.)$/u', $title) === 1), 0, self::TITLE_PAGES_PER_RUN, true);

        if ($cut === []) {
            return $links;
        }

        $urls = array_keys($cut);
        $responses = Http::pool(fn (Pool $pool): array => array_map(
            fn (string $url) => $pool->withUserAgent(NewsSearch::USER_AGENT)->timeout(self::TIMEOUT_SECONDS)->get($url),
            $urls,
        ), concurrency: self::CONCURRENCY);

        foreach ($urls as $index => $url) {
            $response = $responses[$index] ?? null;

            if ($response instanceof Response && $response->successful()) {
                $links[$url] = self::fullTitle(self::utf8Body($response), $cut[$url]) ?? $cut[$url];
            }
        }

        return $links;
    }

    private static function fullTitle(string $html, string $cutTitle): ?string
    {
        $stem = rtrim((string) preg_replace('/(?:…|\.+)$/u', '', $cutTitle));

        foreach (['/<h1[^>]*>(.*?)<\/h1>/is', '/<title[^>]*>(.*?)<\/title>/is'] as $tag) {
            if (preg_match($tag, $html, $match) !== 1) {
                continue;
            }

            $title = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5)));

            if (mb_strlen($title) > mb_strlen($stem) && mb_stripos($title, $stem) === 0) {
                return $title;
            }
        }

        return null;
    }

    /**
     * The page as UTF-8; some government sites still send the Turkish Windows charset.
     */
    private static function utf8Body(Response $response): string
    {
        $body = $response->body();
        $charset = Str::match('/charset=["\']?([\w-]+)/i', $response->header('Content-Type'))
            ?: Str::match('/<meta[^>]+charset=["\']?([\w-]+)/i', substr($body, 0, 4096));

        if ($charset === '' || strtolower($charset) === 'utf-8') {
            return $body;
        }

        try {
            return mb_convert_encoding($body, 'UTF-8', $charset);
        } catch (ValueError) {
            return $body;
        }
    }

    /**
     * A source's first reading finds links of past days; their date is only an estimate, so trackers skip them.
     *
     * @param  array<string, string>  $links
     * @return list<array<string, mixed>>
     */
    private function rows(array $links, Source $source): array
    {
        $isFirstReading = ! FeedItem::where('source_id', $source->id)->exists();
        $rows = [];

        foreach ($links as $url => $title) {
            $title = Str::limit(SitemapArchive::cleanTitle($title, $source), 490);
            $rows[] = [
                'source_id' => $source->id,
                'title' => $title,
                'url' => $url,
                'url_hash' => sha1($url),
                'search_text' => NewsSearch::indexText($title),
                'published_at' => now(),
                'needs_details' => false,
                'date_is_estimate' => $isFirstReading,
                'created_at' => now(),
            ];
        }

        return $rows;
    }
}
