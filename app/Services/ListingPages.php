<?php

namespace App\Services;

use App\Models\FeedItem;
use App\Models\Source;
use Carbon\CarbonImmutable;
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
 * The page gives each link's title and usually its day; a link the list does not date gets the time it was first seen.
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

    /**
     * How many elements above a link may hold its date, as long as they hold no other link.
     */
    private const DATE_LEVELS = 3;

    /**
     * A link text shared by this many links is a label, not a title.
     */
    private const LABEL_LINKS = 3;

    private const MONTHS = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    /**
     * Month names cut to three letters, as SPK lists its dates ("02 Ara 2026").
     */
    private const SHORT_MONTHS = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

    private const DATE = '(?:\d{1,2}([.\/ ])\d{1,2}\1\d{4}|\d{1,2}\s+(?:Ocak|Şubat|Mart|Nisan|Mayıs|Haziran|Temmuz|Ağustos|Eylül|Ekim|Kasım|Aralık|Oca|Şub|Mar|Nis|May|Haz|Tem|Ağu|Eyl|Eki|Kas|Ara)\.?\s+\d{4})';

    /**
     * Read every active source's list page and store article links not seen before. Returns how many were added.
     */
    public function ingest(): int
    {
        $sources = Source::active()->whereNotNull('listing_url')->whereNotNull('listing_pattern')->get()->values();

        $responses = Http::pool(fn (Pool $pool): array => $sources->map(
            fn (Source $source) => $pool->withUserAgent(NewsSearch::USER_AGENT)->withOptions(['verify' => TrustedCertificates::bundle()])->timeout(self::TIMEOUT_SECONDS)->get(self::listingUrl($source)),
        )->all(), concurrency: self::CONCURRENCY);

        $added = 0;

        foreach ($sources as $index => $source) {
            $response = $responses[$index] ?? null;

            if (! $response instanceof Response || $response->failed()) {
                Log::warning('News list page request failed', ['url' => self::listingUrl($source)]);
                $source->markFeedFailed(match (true) {
                    $response instanceof Response => 'HTTP '.$response->status(),
                    $response instanceof Throwable => $response->getMessage(),
                    default => 'Yanıt alınamadı',
                });

                continue;
            }

            try {
                $added += $this->store($source, self::utf8Body($response));
            } catch (Throwable $e) {
                // One odd page must not stop the other sources.
                report($e);
                $source->markFeedFailed($e->getMessage());
            }
        }

        return $added;
    }

    /**
     * The list page to read; "{year}" stands for this year's page, as SPK files its press releases by year.
     */
    private static function listingUrl(Source $source): string
    {
        return str_replace('{year}', (string) now()->year, (string) $source->listing_url);
    }

    private function store(Source $source, string $html): int
    {
        $links = self::articleLinks($html, self::listingUrl($source), (string) $source->listing_pattern);

        if ($links === []) {
            $source->markFeedFailed('Liste sayfasında haber yok');

            return 0;
        }

        $known = FeedItem::whereIn('url_hash', array_map(sha1(...), array_keys($links)))->pluck('url')->all();
        $added = FeedItem::insertOrIgnore($this->rows($this->withFullTitles(array_diff_key($links, array_flip($known))), $source));
        $source->markFeedOk();

        return $added;
    }

    /**
     * Article links of a list page with their titles and listed days, in page order.
     *
     * @return array<string, array{title: string, date: ?CarbonImmutable}>
     */
    public static function articleLinks(string $html, string $pageUrl, string $pattern): array
    {
        if (trim($html) === '') {
            return [];
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        // As entities the text no longer depends on the charset the page's own meta tag announces.
        $document->loadHTML(mb_encode_numericentity($html, [0x80, 0x10FFFF, 0, 0x1FFFFF], 'UTF-8'), LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $xpath = new DOMXPath($document);
        $base = new Uri($pageUrl);
        $anchors = [];
        $titles = [];
        $dates = [];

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

            // The same article is often linked twice (picture and headline); the first link with a title (or date) wins.
            $anchors[$url][] = $anchor;
            $titles[$url] ??= self::linkTitle($anchor, $xpath);
            $dates[$url] ??= self::linkDate($anchor) ?? self::urlDate($url);
        }

        // A text many links share is a label ("Haber detayı için tıklayın."); the card's own heading holds the title.
        $uses = array_count_values(array_filter($titles));

        foreach ($titles as $url => $title) {
            if ($title === null || $uses[$title] >= self::LABEL_LINKS) {
                $heading = null;

                foreach ($anchors[$url] as $anchor) {
                    $heading ??= self::headingTitle($anchor, $xpath);
                }

                $titles[$url] = $heading ?? ($title !== null && $uses[$title] < self::LABEL_LINKS ? $title : null);
            }
        }

        $links = [];

        foreach (array_filter($titles) as $url => $title) {
            $links[$url] = ['title' => $title, 'date' => $dates[$url]];
        }

        // On a list that dates its news, the undated links are menus (Sağlık links hundreds of circulars from its menu).
        if (array_filter($dates) !== []) {
            $links = array_filter($links, fn (array $link): bool => $link['date'] !== null);
        }

        return $links;
    }

    /**
     * The date the list shows in the link or in the element around it that holds no other link.
     */
    private static function linkDate(DOMElement $anchor): ?CarbonImmutable
    {
        $node = $anchor;

        for ($level = 0; $level <= self::DATE_LEVELS; $level++) {
            preg_match_all('/'.self::DATE.'/u', html_entity_decode($node->textContent, ENT_QUOTES | ENT_HTML5), $matches);

            // A later day in a title ("16 Aralık'ta düzenlenecek") is passed over for the list's own date.
            foreach ($matches[0] as $text) {
                if (($date = self::parseDate($text)) !== null) {
                    return $date;
                }
            }

            if ($matches[0] !== []) {
                return null;
            }

            $node = $node->parentNode;

            if (! $node instanceof DOMElement || self::linkCount($node) > 1) {
                return null;
            }
        }

        return null;
    }

    /**
     * The heading of the element around the link that holds no other link, as a card puts its title beside the link.
     */
    private static function headingTitle(DOMElement $anchor, DOMXPath $xpath): ?string
    {
        $node = $anchor;

        for ($level = 0; $level <= self::DATE_LEVELS; $level++) {
            $node = $node->parentNode;

            if (! $node instanceof DOMElement || self::linkCount($node) > 1) {
                return null;
            }

            $heading = $xpath->query('.//h1|.//h2|.//h3|.//h4|.//h5|.//h6', $node)?->item(0);

            // Without a heading the first long text of the block is the title (Rekabet Kurumu's tables).
            if (($title = self::linkTitle($heading instanceof DOMElement ? $heading : $node, $xpath)) !== null) {
                return $title;
            }
        }

        return null;
    }

    /**
     * The day an address names as "20261208-1.htm", as Resmî Gazete files its issues,
     * or ends with as a timestamp ("-20261210171549"), as TBMM does.
     */
    private static function urlDate(string $url): ?CarbonImmutable
    {
        if (preg_match('#/(\d{4})(\d{2})(\d{2})-[^/]*$#', $url, $match) !== 1
            && preg_match('#-(\d{4})(\d{2})(\d{2})\d{6}$#', $url, $match) !== 1) {
            return null;
        }

        return self::parseDate("{$match[3]}.{$match[2]}.{$match[1]}");
    }

    private static function linkCount(DOMElement $element): int
    {
        $hrefs = [];

        foreach ($element->getElementsByTagName('a') as $anchor) {
            $href = trim($anchor->getAttribute('href'));

            // Buttons and in-page anchors lead nowhere else.
            if ($href !== '' && ! str_starts_with($href, 'javascript:') && ! str_starts_with($href, '#')) {
                $hrefs[$href] = true;
            }
        }

        return count($hrefs);
    }

    /**
     * "08.12.2026", "8/12/2026" or "8 Aralık 2026" as the start of that day; null when it is no real date.
     */
    private static function parseDate(string $text): ?CarbonImmutable
    {
        $numbers = array_map(fn (int $month): string => ".{$month}.", range(1, 12));
        // Full names first, so "Mart" is not read as "Mar" with a stray "t".
        $text = str_replace(self::SHORT_MONTHS, $numbers, str_replace(self::MONTHS, $numbers, $text));
        $parts = preg_split('/[\s.\/]+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) !== 3 || ! checkdate((int) $parts[1], (int) $parts[0], (int) $parts[2])) {
            return null;
        }

        $date = CarbonImmutable::create((int) $parts[2], (int) $parts[1], (int) $parts[0]);

        // A later day is an event the news is about ("6 Haziran 2027'de"), not the day it was published.
        return $date->isAfter(today()) ? null : $date;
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
     * @param  array<string, array{title: string, date: ?CarbonImmutable}>  $links
     * @return array<string, array{title: string, date: ?CarbonImmutable}>
     */
    private function withFullTitles(array $links): array
    {
        // shortcut: past TITLE_PAGES_PER_RUN a link keeps its cut title; read the rest in a queued job if a site lists more.
        $cut = array_slice(array_filter($links, fn (array $link): bool => preg_match('/(?:…|\.\.)$/u', $link['title']) === 1), 0, self::TITLE_PAGES_PER_RUN, true);

        if ($cut === []) {
            return $links;
        }

        $urls = array_keys($cut);
        $responses = Http::pool(fn (Pool $pool): array => array_map(
            fn (string $url) => $pool->withUserAgent(NewsSearch::USER_AGENT)->withOptions(['verify' => TrustedCertificates::bundle()])->timeout(self::TIMEOUT_SECONDS)->get($url),
            $urls,
        ), concurrency: self::CONCURRENCY);

        foreach ($urls as $index => $url) {
            $response = $responses[$index] ?? null;

            if ($response instanceof Response && $response->successful()) {
                $links[$url]['title'] = self::fullTitle(self::utf8Body($response), $cut[$url]['title']) ?? $cut[$url]['title'];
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
     * A link the list dates before today keeps that day; others count as published now. On a source's first reading
     * an undated link may be days old, so its date stays an estimate (trackers skip it) until its page is read.
     *
     * @param  array<string, array{title: string, date: ?CarbonImmutable}>  $links
     * @return list<array<string, mixed>>
     */
    private function rows(array $links, Source $source): array
    {
        $isFirstReading = ! FeedItem::where('source_id', $source->id)->exists();
        $rows = [];

        foreach ($links as $url => ['title' => $title, 'date' => $date]) {
            $title = Str::limit(SitemapArchive::cleanTitle($title, $source), 490);
            $isEstimate = $isFirstReading && $date === null;
            $rows[] = [
                'source_id' => $source->id,
                'title' => $title,
                'url' => $url,
                'url_hash' => sha1($url),
                'search_text' => NewsSearch::indexText($title),
                'published_at' => $date !== null && $date->isBefore(today()) ? $date : now(),
                'needs_details' => $isEstimate,
                'date_is_estimate' => $isEstimate,
                'created_at' => now(),
            ];
        }

        return $rows;
    }
}
