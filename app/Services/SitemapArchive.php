<?php

namespace App\Services;

use App\Models\FeedItem;
use App\Models\SitemapFile;
use App\Models\Source;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use SimpleXMLElement;
use Throwable;

/**
 * Builds the historical part of our search index from the sources' own sitemaps.
 *
 * News sites list every article they published in sitemaps, usually one file per month going back years.
 * Each file is tracked in sitemap_files so crawling runs in small resumable batches from the scheduler.
 * Sitemaps rarely carry titles, so entries get a title guessed from the URL slug; the real title and date
 * are read from the article page the first time a search shows it (fillDetails).
 */
class SitemapArchive
{
    /**
     * Articles older than this are not indexed.
     */
    public const SINCE = '2015-01-01';

    private const NEWS_NAMESPACE = 'http://www.google.com/schemas/sitemap-news/0.9';

    private const MAX_DEPTH = 4;

    private const INSERT_CHUNK = 500;

    private const SITEMAP_TIMEOUT_SECONDS = 30;

    private const PAGE_TIMEOUT_SECONDS = 8;

    private const PAGE_CONCURRENCY = 8;

    /**
     * A title ending like "| Türkiye Ekonomisi Haberleri" is a section label; longer endings may be the headline itself.
     */
    private const SECTION_LABEL_MAX_WORDS = 4;

    /**
     * "SON DAKİKA |", "Son dakika haberi:", "Son dakika...", "SON DAKİKA…": a label, not part of the headline.
     * Only with a separator after it, so "Son dakika golüyle kazandı" keeps its words. Sabah uses a capital I as the bar.
     */
    private const BREAKING_NEWS_PREFIX = '/^\s*son\s+dak[iİıI]ka(?:\s+haber(?:[iİ]|ler[iİ]?)?)?(?:\s*[|:!.…\-–—]+|\s+I(?=\s))\s*/iu';

    /**
     * Words that decorate a site name in page titles ("Sözcü Gazetesi", "Ekonomim.com", "Son Dakika Haberleri").
     */
    private const SITE_NAME_FILLER = ['gazetesi', 'gazete', 'haber', 'haberleri', 'haberler', 'son', 'dakika', 'online', 'tv', 'www', 'com', 'tr', 'net', 'org'];

    /**
     * Sitemaps of things that are not articles (photos, listings, people, utility pages). Video pages are kept: TV news sites publish much of their news as video.
     * The second half holds reference pages news sites list too: stock quotes, funds, prayer times, hadiths, fixtures,
     * horoscopes, dictionaries, calculators, lottery results, site navigation.
     */
    private const SKIPPED_SITEMAPS = '/gallery|galeri|image|photo|foto|podcast|categor|kategori|tag|etiket|author|yazar|writer|person|topic|static|pages|schedule|programme|eczane|lettered|external|ai-translated|liveblog'
        .'|weather|hava-?durumu|namaz|imsakiye|ezan|postal|posta-?kodu|calorie|kalori|proverb|atasoz|iett|eshot|earthquake|kacpara|altin|doviz|whatitmeans|templates'
        .'|economy|funds|piyasa|hadith|fatwa|dream-interpretation|\/dua\b|prayer|fixture|standing|tournament|-stat\b|\/team\b|-card\b|\/reel\b'
        .'|astroloji|sozluk|bilmece|hesaplama|notecalculation|sans-oyunlari|deprem|livebroadcast|citylist|navigation|programs/i';

    /**
     * Crawl up to $maxFiles due sitemap files. Returns how many files were read and articles found.
     *
     * @return array{files: int, items: int}
     */
    public function crawl(int $maxFiles): array
    {
        Source::active()->where('crawl_sitemaps', true)->whereDoesntHave('sitemapFiles')->get()
            ->each(fn (Source $source) => $this->discover($source));

        $read = 0;
        $items = 0;
        $attempted = [];

        // One file per source per round, so a site with thousands of files can't starve the others.
        // Indexes register new files as they are read, so rounds continue until the budget is spent.
        while ($read < $maxFiles) {
            $sourceIds = $this->dueFiles($attempted)->reorder()->distinct()->pluck('source_id');

            if ($sourceIds->isEmpty()) {
                break;
            }

            foreach ($sourceIds as $sourceId) {
                $file = $this->dueFiles($attempted)->where('source_id', $sourceId)->with('source')->first();

                if ($file === null || $read >= $maxFiles) {
                    continue;
                }

                $attempted[] = $file->id;
                $items += $this->crawlFile($file);
                $read++;
            }
        }

        return ['files' => $read, 'items' => $items];
    }

    /**
     * Due files of crawlable sources in crawl order: undated files (roots, indexes, "latest" lists) first so every
     * archive is discovered early, then the newest months.
     *
     * @param  list<int>  $exceptIds
     * @return Builder<SitemapFile>
     */
    private function dueFiles(array $exceptIds): Builder
    {
        return SitemapFile::query()
            ->due()
            ->whereNotIn('id', $exceptIds)
            ->whereHas('source', fn ($q) => $q->where('is_active', true)->where('crawl_sitemaps', true))
            ->orderByDesc('is_index')
            ->orderByRaw('period is not null')
            ->orderByRaw('crawled_at is not null')
            ->orderByDesc('period');
    }

    /**
     * Register a source's root sitemaps: its set sitemap_url, else the ones robots.txt lists, else /sitemap.xml.
     */
    public function discover(Source $source): void
    {
        $roots = $source->sitemap_url !== null ? [$source->sitemap_url] : $this->robotsSitemaps($source);

        if ($roots === []) {
            $roots = ['https://www.'.Source::bareDomain($source->domain).'/sitemap.xml'];
        }

        $this->register($source, array_map(fn (string $url): array => ['url' => $url, 'lastmod' => null], $roots), 0);
    }

    /**
     * Read the real title and publication date of sitemap entries from their article pages.
     *
     * @param  Collection<int, FeedItem>  $items
     */
    public function fillDetails(Collection $items): void
    {
        $items = $items->where('needs_details', true)->values();

        if ($items->isEmpty()) {
            return;
        }

        $items->loadMissing('source');

        $responses = Http::pool(fn (Pool $pool): array => $items->map(
            fn (FeedItem $item) => $pool->withUserAgent(NewsSearch::USER_AGENT)->withOptions(['verify' => TrustedCertificates::bundle()])->timeout(self::PAGE_TIMEOUT_SECONDS)->get($item->url),
        )->all(), concurrency: self::PAGE_CONCURRENCY);

        foreach ($items as $index => $item) {
            $response = $responses[$index] ?? null;

            // Network errors may pass; any HTTP answer is final, so a missing page keeps its URL title.
            if (! $response instanceof Response) {
                continue;
            }

            $html = $response->successful() ? $response->body() : '';
            $title = self::pageTitle($html);
            $title = $title !== null ? self::cleanTitle($title, $item->source) : null;
            $publishedAt = self::pagePublishedAt($html);

            // A page without a date leaves the estimate as it was; it is not read again either way.
            $item->forceFill(array_filter([
                'title' => $title !== null ? Str::limit($title, 490) : null,
                'search_text' => $title !== null ? NewsSearch::indexText($title.' '.self::slugWords($item->url)) : null,
                'published_at' => $publishedAt,
            ]) + ['needs_details' => false, 'date_is_estimate' => $publishedAt === null && $item->date_is_estimate])->save();
        }
    }

    private function crawlFile(SitemapFile $file): int
    {
        $xml = $this->fetchXml($file->url);

        if ($xml === null) {
            // crawled_at stays as it was, so the file is tried again next run until MAX_FAILURES.
            $file->forceFill(['failures' => $file->failures + 1, 'error' => 'Okunamadı'])->save();

            return 0;
        }

        $count = 0;

        if ($xml->getName() === 'sitemapindex') {
            $children = [];

            foreach ($xml->sitemap as $sitemap) {
                $children[] = ['url' => trim((string) $sitemap->loc), 'lastmod' => self::date((string) $sitemap->lastmod)];
            }

            $count = $this->register($file->source, $children, $file->depth + 1);
        } elseif ($xml->getName() === 'urlset') {
            $count = $this->storeArticles($file->source, $xml, $file->period);
        }

        $file->forceFill([
            'is_index' => $xml->getName() === 'sitemapindex',
            'crawled_at' => now(),
            'item_count' => $count,
            'failures' => 0,
            'error' => null,
        ])->save();

        return $xml->getName() === 'urlset' ? $count : 0;
    }

    /**
     * Track new sitemap files and refresh the lastmod of known ones. Returns how many were kept.
     *
     * @param  list<array{url: string, lastmod: ?CarbonImmutable}>  $sitemaps
     */
    private function register(Source $source, array $sitemaps, int $depth): int
    {
        if ($depth > self::MAX_DEPTH) {
            return 0;
        }

        $since = CarbonImmutable::parse(self::SINCE)->startOfMonth();
        $rows = [];

        foreach ($sitemaps as $sitemap) {
            $period = self::period($sitemap['url']);

            if (! Str::startsWith($sitemap['url'], ['http://', 'https://'])
                || self::skipsSitemap($sitemap['url'])
                || ($period !== null && $period->lessThan($since))) {
                continue;
            }

            $rows[sha1($sitemap['url'])] = [
                'source_id' => $source->id,
                'url' => $sitemap['url'],
                'url_hash' => sha1($sitemap['url']),
                'depth' => $depth,
                'period' => $period?->toDateString(),
                'lastmod' => $sitemap['lastmod'],
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk(array_values($rows), self::INSERT_CHUNK) as $chunk) {
            SitemapFile::upsert($chunk, ['url_hash'], ['lastmod', 'updated_at']);
        }

        return count($rows);
    }

    private function storeArticles(Source $source, SimpleXMLElement $xml, ?CarbonImmutable $period): int
    {
        $since = CarbonImmutable::parse(self::SINCE);
        $rows = [];

        foreach ($xml->url as $entry) {
            $url = trim((string) $entry->loc);
            $news = $entry->children(self::NEWS_NAMESPACE)->news;
            $newsTitle = trim(html_entity_decode((string) ($news->title ?? ''), ENT_QUOTES | ENT_HTML5));
            $title = $newsTitle !== '' ? $newsTitle : self::slugTitle($url);
            [$publishedAt, $isEstimate] = self::entryDate($entry, $news, $period);

            if (! Str::startsWith($url, ['http://', 'https://']) || $title === '' || $publishedAt === null || $publishedAt->lessThan($since)) {
                continue;
            }

            $rows[sha1($url)] = [
                'source_id' => $source->id,
                'title' => Str::limit($title, 490),
                'url' => $url,
                'url_hash' => sha1($url),
                // A slug-based title already is the slug's words; index them once.
                'search_text' => NewsSearch::indexText($newsTitle !== '' ? $newsTitle.' '.self::slugWords($url) : $title),
                'published_at' => $publishedAt,
                'needs_details' => $newsTitle === '' || $isEstimate,
                'date_is_estimate' => $isEstimate,
                'created_at' => now(),
            ];
        }

        foreach (array_chunk(array_values($rows), self::INSERT_CHUNK) as $chunk) {
            FeedItem::insertOrIgnore($chunk);

            // Only a monthly file knows the article's month; an undated list's lastmod may be an edit date.
            if ($period !== null) {
                $this->correctUnreadDates($chunk);
            }
        }

        return count($rows);
    }

    /**
     * An entry's date: Google News' publication date, else lastmod. In a monthly file, a lastmod outside the month is
     * a later edit; the article dates from that month, so it gets the month's last moment (no later than now) as an estimate.
     *
     * @return array{0: ?CarbonImmutable, 1: bool}
     */
    private static function entryDate(SimpleXMLElement $entry, ?SimpleXMLElement $news, ?CarbonImmutable $period): array
    {
        $newsDate = self::date((string) ($news->publication_date ?? ''));

        if ($newsDate !== null) {
            return [$newsDate, false];
        }

        $lastmod = self::date((string) $entry->lastmod);

        if ($period === null) {
            return [$lastmod, false];
        }

        if ($lastmod !== null && $lastmod->isSameMonth($period)) {
            return [$lastmod, false];
        }

        return [$period->endOfMonth()->startOfSecond()->min(now()->toImmutable()->startOfSecond()), true];
    }

    /**
     * Entries stored before (with an edit date) whose page was not read yet take the date read from the sitemap now.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function correctUnreadDates(array $rows): void
    {
        $byHash = collect($rows)->keyBy('url_hash');

        FeedItem::query()
            ->whereIn('url_hash', $byHash->keys())
            ->where('needs_details', true)
            ->get(['id', 'url_hash', 'published_at', 'date_is_estimate'])
            ->each(function (FeedItem $item) use ($byHash): void {
                $row = $byHash[$item->url_hash];

                if (! $item->published_at->equalTo($row['published_at']) || $item->date_is_estimate !== $row['date_is_estimate']) {
                    FeedItem::whereKey($item->id)->update(['published_at' => $row['published_at'], 'date_is_estimate' => $row['date_is_estimate']]);
                }
            });
    }

    /**
     * @return list<string>
     */
    private function robotsSitemaps(Source $source): array
    {
        $domain = Source::bareDomain($source->domain);

        foreach (['https://www.'.$domain.'/robots.txt', 'https://'.$domain.'/robots.txt'] as $robotsUrl) {
            $body = $this->fetch($robotsUrl);

            if ($body !== null && preg_match_all('/^\s*sitemap:\s*(\S+)/im', $body, $matches)) {
                return array_values(array_unique($matches[1]));
            }
        }

        return [];
    }

    private function fetchXml(string $url): ?SimpleXMLElement
    {
        $body = $this->fetch($url);

        if ($body === null) {
            return null;
        }

        // Some sites serve .xml.gz files as-is rather than with Content-Encoding.
        if (str_starts_with($body, "\x1f\x8b")) {
            $body = (string) @gzdecode($body);
        }

        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($body, SimpleXMLElement::class, LIBXML_NOCDATA | LIBXML_NONET | LIBXML_PARSEHUGE);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            Log::warning('Sitemap returned invalid XML', ['url' => $url]);

            return null;
        }

        return $xml;
    }

    private function fetch(string $url): ?string
    {
        try {
            $response = Http::withUserAgent(NewsSearch::USER_AGENT)
                ->accept('application/xml, text/xml;q=0.9, text/plain;q=0.8, */*;q=0.7')
                ->timeout(self::SITEMAP_TIMEOUT_SECONDS)
                ->get($url);
        } catch (Throwable $e) {
            Log::warning('Sitemap request errored', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }

        if ($response->failed()) {
            Log::warning('Sitemap request failed', ['url' => $url, 'status' => $response->status()]);

            return null;
        }

        return $response->body();
    }

    /**
     * The month a sitemap file covers, from URLs like posts-2024-3.xml, 2024/03, year=2024&month=3 or post_202403.
     */
    public static function period(string $url): ?CarbonImmutable
    {
        if (! preg_match('/(?<!\d)((?:19|20)\d{2})(?:[-_\/]|&(?:amp;)?month=)(\d{1,2})(?!\d)/', $url, $match)
            && ! preg_match('/(?<!\d)((?:19|20)\d{2})(0[1-9]|1[0-2])(?!\d)/', $url, $match)) {
            return null;
        }

        $month = (int) $match[2];

        return $month >= 1 && $month <= 12 ? CarbonImmutable::create((int) $match[1], $month, 1) : null;
    }

    /**
     * A readable title from an article URL: the path segment holding the slug, without ids and extensions.
     */
    public static function slugTitle(string $url): string
    {
        return Str::ucfirst(self::slugWords($url));
    }

    private static function slugWords(string $url): string
    {
        $segments = explode('/', (string) parse_url($url, PHP_URL_PATH));
        $slug = collect($segments)->map(fn (string $segment): string => rawurldecode($segment))
            ->sortByDesc(fn (string $segment): int => substr_count($segment, '-'))
            ->first() ?? '';

        // Drop the extension and a trailing article id (".../gta-6-oyunu-yasaklandi-965999.html").
        $slug = (string) preg_replace(['/\.[a-z]{2,5}$/i', '/-\d+$/'], '', $slug);

        return trim((string) preg_replace('/[-_\s]+/', ' ', $slug));
    }

    private static function pageTitle(string $html): ?string
    {
        $title = self::meta($html, 'og:title');

        if ($title === null && preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $match)) {
            $title = $match[1];
        }

        $title = $title !== null ? trim(html_entity_decode(strip_tags($title), ENT_QUOTES | ENT_HTML5)) : '';

        return $title !== '' ? $title : null;
    }

    /**
     * Whether a sitemap lists pages that are not news (photos, listings, stock quotes, prayer times...), so it is not crawled.
     */
    public static function skipsSitemap(string $url): bool
    {
        return preg_match(self::SKIPPED_SITEMAPS, $url) === 1;
    }

    /**
     * A title as readers should see it: no "SON DAKİKA |" style prefix, no site name or section label at the end.
     * Every title is cleaned this way, whether it comes from a feed, Bing or the article page.
     */
    public static function cleanTitle(string $title, Source $source): string
    {
        // Some feeds put line breaks inside a title; one line also lets the site name at the end be found.
        $title = trim((string) preg_replace('/\s+/u', ' ', $title));
        $withoutPrefix = trim((string) preg_replace(self::BREAKING_NEWS_PREFIX, '', $title));

        return self::withoutSiteName($withoutPrefix !== '' ? $withoutPrefix : $title, $source);
    }

    /**
     * Page titles often end with the site's name ("... - Sözcü Gazetesi", "... | STAR") or a section label
     * ("... | Türkiye Ekonomisi Haberleri", "... | Video"). Those endings are dropped, one at a time from the end.
     * A site name must match the source name or domain apart from words like "gazetesi" or "com", so a title like
     * "... - Dünya Kupası" on the Dünya newspaper keeps its ending.
     */
    public static function withoutSiteName(string $title, Source $source): string
    {
        while (preg_match('/^(.+?)\s+[-|–—]+\s+([^-|–—]+)$/u', $title, $match) && self::isTitleSuffix($match[2], $source)) {
            $title = trim($match[1]);
        }

        return $title;
    }

    private static function isTitleSuffix(string $suffix, Source $source): bool
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($suffix)), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $isSectionLabel = in_array($words, [['video'], ['video', 'izle']], true)
            || (count($words) <= self::SECTION_LABEL_MAX_WORDS && in_array(end($words), ['haberleri', 'haberler'], true));

        if ($isSectionLabel) {
            return true;
        }

        $name = self::nameWords($suffix);

        return $name !== '' && in_array($name, [
            self::nameWords($source->name),
            self::nameWords(Str::before(Source::bareDomain($source->domain), '.')),
        ], true);
    }

    private static function nameWords(string $name): string
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($name)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_diff($words, self::SITE_NAME_FILLER));
    }

    private static function pagePublishedAt(string $html): ?CarbonImmutable
    {
        $date = self::meta($html, 'article:published_time');

        if ($date === null && preg_match('/"datePublished"\s*:\s*"([^"]+)"/', $html, $match)) {
            $date = $match[1];
        }

        return $date !== null ? self::date($date) : null;
    }

    private static function meta(string $html, string $property): ?string
    {
        $name = preg_quote($property, '/');
        // A double-quoted value may hold apostrophes ("Aşgın'dan") and the other way round.
        $value = '(?:"([^"]*)"|\'([^\']*)\')';

        if (preg_match('/<meta[^>]+(?:property|name)=["\']'.$name.'["\'][^>]*content='.$value.'/i', $html, $match)
            || preg_match('/<meta[^>]+content='.$value.'[^>]*(?:property|name)=["\']'.$name.'["\']/i', $html, $match)) {
            return ($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? '');
        }

        return null;
    }

    private static function date(string $value): ?CarbonImmutable
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            // The database keeps whole seconds; fractions would make stored and read dates never compare equal.
            return CarbonImmutable::parse(trim($value))->setTimezone(config('app.timezone'))->startOfSecond();
        } catch (Throwable) {
            return null;
        }
    }
}
