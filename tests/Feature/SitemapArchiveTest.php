<?php

namespace Tests\Feature;

use App\Models\ArchiveSearch;
use App\Models\Article;
use App\Models\FeedItem;
use App\Models\Plan;
use App\Models\SitemapFile;
use App\Models\Source;
use App\Models\User;
use App\Services\SitemapArchive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SitemapArchiveTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 12:00:00');
    }

    public function test_crawl_follows_robots_sitemaps_and_stores_articles_back_to_2015(): void
    {
        $source = Source::factory()->create(['name' => 'A Haber', 'domain' => 'ahaber.com.tr']);
        $this->fakeAhaber();

        $result = app(SitemapArchive::class)->crawl(10);

        $this->assertSame(['files' => 4, 'items' => 2], $result);
        $this->assertSame(
            [
                'https://www.ahaber.com.tr/sitemap/index.xml',
                'https://www.ahaber.com.tr/sitemap/post.xml',
                'https://www.ahaber.com.tr/sitemaparchives/post/2025-10.xml',
                'https://www.ahaber.com.tr/sitemaparchives/post/2026-12.xml',
            ],
            SitemapFile::orderBy('url')->pluck('url')->all(),
        );

        $item = FeedItem::where('url', 'https://www.ahaber.com.tr/gundem/corum-belediye-baskani-halil-ibrahim-asgin-konustu-123456')->sole();
        $this->assertSame($source->id, $item->source_id);
        $this->assertSame('Corum belediye baskani halil ibrahim asgin konustu', $item->title);
        $this->assertTrue($item->needs_details);
        $this->assertSame('2025-10-14', $item->published_at->toDateString());
    }

    public function test_past_months_are_read_once_while_indexes_and_the_current_month_refresh_daily(): void
    {
        Source::factory()->create(['domain' => 'ahaber.com.tr']);
        $this->fakeAhaber();
        app(SitemapArchive::class)->crawl(10);

        $this->travel(25)->hours();
        $this->fakeAhaber();
        app(SitemapArchive::class)->crawl(10);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '2025-10.xml'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '2026-12.xml'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'sitemap/post.xml'));
    }

    public function test_each_source_gets_its_turn_so_big_sites_do_not_starve_the_rest(): void
    {
        $big = Source::factory()->create(['domain' => 'ntv.com.tr', 'sitemap_url' => 'https://www.ntv.com.tr/sitemaps']);
        $small = Source::factory()->create(['domain' => 'diken.com.tr', 'sitemap_url' => 'https://www.diken.com.tr/news-sitemap.xml']);
        Http::fake([
            'www.ntv.com.tr/sitemaps' => Http::response($this->index(array_map(fn (int $page): string => "https://www.ntv.com.tr/story-sitemap/{$page}", range(1, 20)))),
            'www.ntv.com.tr/story-sitemap/*' => Http::response($this->urlset([])),
            'www.diken.com.tr/*' => Http::response($this->urlset([])),
        ]);

        app(SitemapArchive::class)->crawl(4);

        $this->assertSame(1, $small->sitemapFiles()->whereNotNull('crawled_at')->count());
        $this->assertSame(3, $big->sitemapFiles()->whereNotNull('crawled_at')->count());
    }

    public function test_paged_undated_files_are_reread_monthly_not_daily(): void
    {
        $source = Source::factory()->create(['domain' => 'ntv.com.tr', 'sitemap_url' => 'https://www.ntv.com.tr/sitemaps']);
        Http::fake([
            'www.ntv.com.tr/sitemaps' => Http::response($this->index(['https://www.ntv.com.tr/story-sitemap/955', 'https://www.ntv.com.tr/weather-sitemap'])),
            'www.ntv.com.tr/story-sitemap/955' => Http::response($this->urlset([['https://www.ntv.com.tr/gundem/meclis-yeni-yasayi-kabul-etti-1754728', '2026-12-08T10:00:00+03:00']])),
        ]);
        app(SitemapArchive::class)->crawl(10);
        $this->assertSame(2, $source->sitemapFiles()->count());

        $this->travel(2)->days();
        Http::fake();
        app(SitemapArchive::class)->crawl(10);
        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://www.ntv.com.tr/sitemaps');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'story-sitemap'));

        $this->travel(31)->days();
        app(SitemapArchive::class)->crawl(10);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'story-sitemap/955'));
    }

    public function test_failed_files_are_retried_then_rest_for_a_day(): void
    {
        Source::factory()->create(['domain' => 'euronews.com', 'sitemap_url' => 'https://tr.euronews.com/sitemap/articles-2024-05.xml']);
        $isDown = true;
        Http::fake(function () use (&$isDown) {
            return $isDown
                ? Http::response('', 406)
                : Http::response($this->urlset([['https://tr.euronews.com/2024/05/02/secim-sonuclari', '2024-05-02T10:00:00+02:00']]));
        });
        $archive = app(SitemapArchive::class);

        foreach (range(1, 4) as $run) {
            $archive->crawl(10);
        }

        Http::assertSentCount(3);
        $this->assertSame(3, SitemapFile::sole()->failures);

        $this->travel(25)->hours();
        $isDown = false;
        $archive->crawl(10);

        $this->assertSame(0, SitemapFile::sole()->failures);
        $this->assertSame(1, FeedItem::count());
    }

    public function test_google_news_sitemap_titles_are_used_as_they_are(): void
    {
        Source::factory()->create(['domain' => 'aa.com.tr', 'sitemap_url' => 'https://www.aa.com.tr/tr/SiteMap/News']);
        Http::fake(['www.aa.com.tr/tr/SiteMap/News' => Http::response(
            '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">'
            .'<url><loc>https://www.aa.com.tr/tr/gundem/borsa-gunu-yukselisle-tamamladi/4153370</loc>'
            .'<news:news><news:publication_date>2026-12-09T06:25:21+03:00</news:publication_date><news:title>Borsa günü yükselişle tamamladı</news:title></news:news></url>'
            .'</urlset>',
        )]);

        app(SitemapArchive::class)->crawl(10);

        $item = FeedItem::sole();
        $this->assertSame('Borsa günü yükselişle tamamladı', $item->title);
        $this->assertFalse($item->needs_details);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'robots.txt'));
    }

    public function test_sources_set_not_to_crawl_are_skipped(): void
    {
        Source::factory()->create(['domain' => 'reuters.com', 'crawl_sitemaps' => false]);
        Http::fake();

        $this->assertSame(['files' => 0, 'items' => 0], app(SitemapArchive::class)->crawl(10));
        Http::assertNothingSent();
    }

    public function test_archive_search_finds_sitemap_articles_and_reads_their_real_title_and_date(): void
    {
        Source::factory()->create(['name' => 'A Haber', 'domain' => 'ahaber.com.tr']);
        $this->fakeAhaber();
        app(SitemapArchive::class)->crawl(10);

        Http::fake([
            'www.bing.com/*' => Http::response('', 500),
            'www.ahaber.com.tr/gundem/*' => Http::response(
                '<html><head><meta content="Çorum Belediye Başkanı Halil İbrahim Aşgın\'dan açıklama" property="og:title">'
                .'<meta property="article:published_time" content="2025-10-13T09:30:00+03:00"></head></html>',
            ),
        ]);
        $user = User::factory()->create(['plan_id' => Plan::factory()->create(['price_monthly' => 14900, 'has_archive_search' => true])->id]);

        $this->actingAs($user)
            ->get(route('articles.archive', ['q' => '"halil ibrahim aşgın"', 'from' => '2015-01-01', 'to' => '2026-12-08']))
            ->assertOk()
            ->assertSee('Çorum Belediye Başkanı Halil İbrahim Aşgın&#039;dan açıklama', false)
            ->assertDontSee('Futbol');

        $item = FeedItem::where('url', 'like', '%asgin%')->sole();
        $this->assertFalse($item->needs_details);
        $this->assertSame('2025-10-13 06:30', $item->published_at->utc()->format('Y-m-d H:i'));
    }

    public function test_saved_search_gets_real_titles_for_results_beyond_the_first_page_in_the_background(): void
    {
        $source = Source::factory()->create(['name' => 'Sözcü', 'domain' => 'sozcu.com.tr']);
        $urls = collect(range(1, 25))->map(fn (int $n): string => "https://www.sozcu.com.tr/merkez-bankasi-haberi-{$n}-p{$n}");
        $urls->each(fn (string $url, int $index) => FeedItem::create([
            'source_id' => $source->id,
            'url' => $url,
            'url_hash' => sha1($url),
            'title' => 'Merkez bankasi haberi',
            'search_text' => ' merkez bankasi haberi ',
            'published_at' => now()->subDays($index + 1),
            'needs_details' => true,
        ]));

        Http::fake([
            'www.bing.com/*' => Http::response('', 500),
            'www.sozcu.com.tr/*' => fn (Request $request) => Http::response(
                '<html><head><title>Merkez Bankası haberi '.Str::afterLast($request->url(), '-p').' - Sözcü Gazetesi</title></head></html>',
            ),
        ]);
        $user = User::factory()->create(['plan_id' => Plan::factory()->create(['price_monthly' => 14900, 'has_archive_search' => true])->id]);

        $this->actingAs($user)
            ->get(route('articles.archive', ['q' => '"merkez bankası"', 'from' => '2026-10-01', 'to' => '2026-12-08']))
            ->assertOk();

        $results = collect($user->archiveSearches()->sole()->results);
        $this->assertCount(25, $results);
        $this->assertSame([], $results->pluck('title')->reject(fn (string $title): bool => str_starts_with($title, 'Merkez Bankası haberi '))->all());
        $this->assertSame('Merkez Bankası haberi 25', $results->last()['title']);
        $this->assertSame(0, FeedItem::where('needs_details', true)->count());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function siteNameCases(): array
    {
        return [
            'dash and newspaper word' => ['Rezervler azaldı - Sözcü Gazetesi', 'Rezervler azaldı'],
            'pipe and caps' => ['Gözler TBMM\'de | SÖZCÜ', 'Gözler TBMM\'de'],
            'domain' => ['Rezervler azaldı - sozcu.com.tr', 'Rezervler azaldı'],
            'other ending kept' => ['Arjantin kazandı - Dünya Kupası', 'Arjantin kazandı - Dünya Kupası'],
            'no separator' => ['Sözcü yazarı açıkladı', 'Sözcü yazarı açıkladı'],
            'section label' => ['Rezervler azaldı | Türkiye Ekonomisi Haberleri', 'Rezervler azaldı'],
            'all-filler section label' => ['Faiz kararı | Son Dakika Haberleri', 'Faiz kararı'],
            'video then site name' => ['Faiz indirimi geldi! | Video | SÖZCÜ', 'Faiz indirimi geldi!'],
            'long ending ending in haberler kept' => ['Gündem - Bakan açıkladı ve yeni haberler geliyor', 'Gündem - Bakan açıkladı ve yeni haberler geliyor'],
            'breaking news prefix' => ['SON DAKİKA | Faiz kararı açıklandı', 'Faiz kararı açıklandı'],
            'breaking news story prefix' => ['SON DAKİKA HABERİ: Deprem oldu - Sözcü', 'Deprem oldu'],
            'breaking news list prefix' => ['Son dakika haberler | Bakan açıkladı', 'Bakan açıkladı'],
            'breaking news words in the title kept' => ['Son dakika golüyle kazandı', 'Son dakika golüyle kazandı'],
            'watch video label' => ['Bakan konuştu - VİDEO İZLE', 'Bakan konuştu'],
            'breaking news word prefix' => ['SON DAKİKA HABER | Bedir Mutabakatı imzalandı', 'Bedir Mutabakatı imzalandı'],
            'breaking news dots' => ['Son dakika... Fon soruşturması', 'Fon soruşturması'],
            'breaking news ellipsis' => ['SON DAKİKA… Beraat kararı', 'Beraat kararı'],
            'capital I as a bar' => ['SON DAKİKA I İstanbul zirvesi', 'İstanbul zirvesi'],
            'line breaks before the site name' => ["Türkiye hiç uyumaz!\nHepsi aynı gün oldu. | Sözcü", 'Türkiye hiç uyumaz! Hepsi aynı gün oldu.'],
        ];
    }

    public function test_migration_cleans_titles_already_stored(): void
    {
        $source = Source::factory()->create(['name' => 'Sözcü', 'domain' => 'sozcu.com.tr']);
        $item = FeedItem::create([
            'source_id' => $source->id,
            'url' => 'https://www.sozcu.com.tr/a',
            'url_hash' => sha1('https://www.sozcu.com.tr/a'),
            'title' => 'Rezervler azaldı - Sözcü Gazetesi',
            'search_text' => ' rezervler azaldi ',
            'published_at' => now(),
        ]);
        $saved = ArchiveSearch::factory()->create(['results' => [
            ['title' => 'Faiz kararı | Türkiye Ekonomisi Haberleri', 'url' => 'https://www.sozcu.com.tr/b', 'source_name' => 'Sözcü', 'published_at' => now()->toIso8601String()],
            ['title' => 'Arjantin kazandı - Dünya Kupası', 'url' => 'https://x.test/c', 'source_name' => 'Silinmiş', 'published_at' => now()->toIso8601String()],
        ]]);

        (require database_path('migrations/2026_12_09_211149_strip_site_names_from_article_titles.php'))->up();

        $this->assertSame('Rezervler azaldı', $item->fresh()->title);
        $this->assertSame(['Faiz kararı', 'Arjantin kazandı - Dünya Kupası'], array_column($saved->fresh()->results, 'title'));
    }

    public function test_migration_cleans_feed_and_bing_titles_already_stored(): void
    {
        $source = Source::factory()->create(['name' => 'Yeni Şafak', 'domain' => 'yenisafak.com']);
        $item = FeedItem::create([
            'source_id' => $source->id, 'url' => 'https://www.yenisafak.com/a', 'url_hash' => sha1('https://www.yenisafak.com/a'),
            'title' => 'SON DAKİKA | Bakan konuştu - VİDEO İZLE', 'search_text' => ' bakan konustu ', 'published_at' => now(),
        ]);
        $kept = FeedItem::create([
            'source_id' => $source->id, 'url' => 'https://www.yenisafak.com/b', 'url_hash' => sha1('https://www.yenisafak.com/b'),
            'title' => 'Son dakika golüyle kazandı', 'search_text' => ' son dakika ', 'published_at' => now(),
        ]);
        $saved = ArchiveSearch::factory()->create(['results' => [
            ['title' => 'Faiz kararı - Yeni Şafak', 'url' => 'https://www.yenisafak.com/c', 'source_name' => 'Yeni Şafak', 'published_at' => now()->toIso8601String()],
        ]]);

        (require database_path('migrations/2026_12_10_130000_clean_breaking_news_prefixes_from_titles.php'))->up();

        $this->assertSame('Bakan konuştu', $item->fresh()->title);
        $this->assertSame('Son dakika golüyle kazandı', $kept->fresh()->title);
        $this->assertSame(['Faiz kararı'], array_column($saved->fresh()->results, 'title'));
    }

    public function test_migration_cleans_prefix_forms_missed_by_the_first_clean_up(): void
    {
        $source = Source::factory()->create(['name' => 'Sabah', 'domain' => 'sabah.com.tr']);
        $item = FeedItem::create([
            'source_id' => $source->id, 'url' => 'https://www.sabah.com.tr/a', 'url_hash' => sha1('https://www.sabah.com.tr/a'),
            'title' => 'SON DAKİKA… Beraat kararı', 'search_text' => ' beraat ', 'published_at' => now(),
        ]);
        $multiLine = FeedItem::create([
            'source_id' => $source->id, 'url' => 'https://www.sabah.com.tr/b', 'url_hash' => sha1('https://www.sabah.com.tr/b'),
            'title' => "Türkiye hiç uyumaz!\nHepsi aynı gün oldu. | Sabah", 'search_text' => ' turkiye ', 'published_at' => now(),
        ]);

        (require database_path('migrations/2026_12_10_140000_clean_remaining_breaking_news_prefixes.php'))->up();

        $this->assertSame('Beraat kararı', $item->fresh()->title);
        $this->assertSame('Türkiye hiç uyumaz! Hepsi aynı gün oldu.', $multiLine->fresh()->title);
    }

    public function test_migration_drops_items_whose_date_an_update_overwrote_and_queues_their_sitemaps_again(): void
    {
        $damagedSource = Source::factory()->create();
        $healthySource = Source::factory()->create();
        $item = fn (Source $source, string $url, string $publishedAt, string $createdAt): FeedItem => FeedItem::forceCreate([
            'source_id' => $source->id, 'url' => $url, 'url_hash' => sha1($url), 'title' => 'Haber', 'search_text' => ' haber ',
            'published_at' => $publishedAt, 'created_at' => $createdAt,
        ]);
        $overwritten = $item($damagedSource, 'https://a.test/1', '2026-12-09 18:09:11', '2026-12-09 15:00:00');
        $old = $item($damagedSource, 'https://a.test/2', '2026-10-05 09:00:00', '2026-12-09 15:00:00');
        $slightlyAhead = $item($healthySource, 'https://b.test/1', '2026-12-09 15:05:00', '2026-12-09 15:00:00');
        $file = fn (Source $source): SitemapFile => SitemapFile::forceCreate([
            'source_id' => $source->id, 'url' => "https://{$source->id}.test/sitemap.xml", 'url_hash' => sha1("{$source->id}"),
            'depth' => 1, 'crawled_at' => now(), 'failures' => 2,
        ]);
        $damagedFile = $file($damagedSource);
        $healthyFile = $file($healthySource);

        (require database_path('migrations/2026_12_09_230100_stop_feed_item_dates_changing_on_update.php'))->up();

        $this->assertModelMissing($overwritten);
        $this->assertModelExists($old);
        $this->assertModelExists($slightlyAhead);
        $this->assertNull($damagedFile->fresh()->crawled_at);
        $this->assertSame(0, $damagedFile->fresh()->failures);
        $this->assertNotNull($healthyFile->fresh()->crawled_at);
    }

    public function test_migration_drops_items_dated_by_the_utc_database_clock(): void
    {
        $damagedSource = Source::factory()->create();
        $healthySource = Source::factory()->create();
        $item = fn (Source $source, string $url, string $publishedAt, string $createdAt): FeedItem => FeedItem::forceCreate([
            'source_id' => $source->id, 'url' => $url, 'url_hash' => sha1($url), 'title' => 'Haber', 'search_text' => ' haber ',
            'published_at' => $publishedAt, 'created_at' => $createdAt,
        ]);
        // Stored 19:45 Istanbul, title filled 21:09 Istanbul: the database wrote 18:09, its UTC clock.
        $overwritten = $item($damagedSource, 'https://a.test/1', '2026-12-09 18:09:11', '2026-12-09 19:45:11');
        $publishedHoursBeforeFeedRead = $item($healthySource, 'https://b.test/1', '2026-12-09 16:30:00', '2026-12-09 20:00:00');
        $outsideSpan = $item($healthySource, 'https://b.test/2', '2026-12-08 18:09:11', '2026-12-08 19:45:11');
        $file = fn (Source $source): SitemapFile => SitemapFile::forceCreate([
            'source_id' => $source->id, 'url' => "https://{$source->id}.test/sitemap.xml", 'url_hash' => sha1("{$source->id}"),
            'depth' => 1, 'crawled_at' => now(), 'failures' => 2,
        ]);
        $damagedFile = $file($damagedSource);
        $healthyFile = $file($healthySource);

        (require database_path('migrations/2026_12_09_230822_recrawl_feed_items_dated_by_the_database_clock.php'))->up();

        $this->assertModelMissing($overwritten);
        $this->assertModelExists($publishedHoursBeforeFeedRead);
        $this->assertModelExists($outsideSpan);
        $this->assertNull($damagedFile->fresh()->crawled_at);
        $this->assertNotNull($healthyFile->fresh()->crawled_at);
    }

    #[DataProvider('siteNameCases')]
    public function test_titles_lose_site_names_section_labels_and_breaking_news_prefixes(string $title, string $expected): void
    {
        $source = new Source(['name' => 'Sözcü', 'domain' => 'sozcu.com.tr']);

        $this->assertSame($expected, SitemapArchive::cleanTitle($title, $source));
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function periodCases(): array
    {
        return [
            'dash month' => ['https://www.ahaber.com.tr/sitemaparchives/post/2011-3.xml', '2011-03-01'],
            'split month file' => ['https://www.sabah.com.tr/sitemaparchives/post/2026-11-1.xml', '2026-11-01'],
            'query string' => ['https://www.sozcu.com.tr/feeds/sitemapposts?year=2026&month=12', '2026-12-01'],
            'compact month' => ['https://www.haberturk.com/sitemap_post_200609.xml', '2006-09-01'],
            'long id is not a month' => ['https://www.ntv.com.tr/story-sitemap/201612345', null],
            'undated' => ['https://www.bloomberght.com/sitemap_news_0.xml', null],
        ];
    }

    #[DataProvider('sitemapFileCases')]
    public function test_sitemaps_of_pages_that_are_not_news_are_skipped(string $url, bool $skipped): void
    {
        $this->assertSame($skipped, SitemapArchive::skipsSitemap($url));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function sitemapFileCases(): array
    {
        $skipped = [
            'stock and market pages' => 'https://www.yenisafak.com/sitemap/economy',
            'investment funds' => 'https://www.yenisafak.com/sitemap/funds',
            'hadith' => 'https://www.yenisafak.com/sitemap/hadith',
            'fatwa' => 'https://www.yenisafak.com/sitemap/fatwa',
            'dream meanings' => 'https://www.yenisafak.com/sitemap/dream-interpretation',
            'prayers' => 'https://www.yenisafak.com/sitemap/dua',
            'prayer times' => 'https://www.yenisafak.com/sitemap/prayer',
            'fixtures' => 'https://www.yenisafak.com/sitemap/fixture',
            'standings' => 'https://www.yenisafak.com/sitemap/standing',
            'tournaments' => 'https://www.yenisafak.com/sitemap/tournament',
            'goal stats' => 'https://www.yenisafak.com/sitemap/goal-stat',
            'assist stats' => 'https://www.yenisafak.com/sitemap/assist-stat',
            'teams' => 'https://www.yenisafak.com/sitemap/team',
            'red cards' => 'https://www.yenisafak.com/sitemap/red-card',
            'reels' => 'https://www.yenisafak.com/sitemap/reel',
            'horoscopes' => 'https://www.sabah.com.tr/sitemap/astroloji.xml',
            'dictionary' => 'https://www.sabah.com.tr/sitemap/sozluk.xml',
            'riddles' => 'https://www.sabah.com.tr/sitemap/bilmeceler.xml',
            'calculators' => 'https://www.sabah.com.tr/sitemap/hesaplamalar.xml',
            'grade calculators' => 'https://www.sabah.com.tr/sitemap/notecalculation.xml',
            'lottery results' => 'https://www.sabah.com.tr/sitemap/sans-oyunlari-sonuclari.xml',
            'earthquake list' => 'https://www.sabah.com.tr/sitemap/sondepremler.xml',
            'live stream' => 'https://www.sabah.com.tr/sitemap/livebroadcast.xml',
            'market data' => 'https://www.haberturk.com/ekonomi/sitemap_piyasa.xml',
            'city list' => 'https://www.haberturk.com/sitemap_yerelhabercitylist.xml',
            'market quotes' => 'https://www.bloomberght.com/sitemap_piyasa.xml',
            'navigation' => 'https://www.dw.com/tr/navigation-sitemap.xml',
            'tv programmes' => 'https://www.trthaber.com/sitemaps/programs-2026-12.xml',
        ];
        $kept = [
            'news' => 'https://www.yenisafak.com/sitemap/news-sitemap',
            'standard articles' => 'https://www.yenisafak.com/sitemap/standard',
            'columns' => 'https://www.yenisafak.com/sitemap/column',
            'video news' => 'https://www.yenisafak.com/sitemap/video',
            'monthly posts' => 'https://www.sabah.com.tr/sitemaparchives/post/2026-10-1.xml',
            'posts' => 'https://www.haberturk.com/sitemap_posts_12.xml',
            'articles' => 'https://www.dw.com/tr/article-sitemap.xml',
            'trt news' => 'https://www.trthaber.com/sitemaps/news-2026-12.xml',
            'bloomberg news' => 'https://www.bloomberght.com/sitemap_news_0.xml',
            'posts by month' => 'https://www.sozcu.com.tr/feeds/sitemapposts?year=2026&month=12',
        ];

        return [
            ...array_map(fn (string $url): array => [$url, true], $skipped),
            ...array_map(fn (string $url): array => [$url, false], array_combine(array_map(fn (string $name): string => "keeps {$name}", array_keys($kept)), $kept)),
        ];
    }

    public function test_migration_drops_pages_that_are_not_news_and_their_sitemaps(): void
    {
        $yenisafak = Source::factory()->create(['name' => 'Yeni Şafak', 'domain' => 'yenisafak.com']);
        $sabah = Source::factory()->create(['name' => 'Sabah', 'domain' => 'sabah.com.tr']);
        $dw = Source::factory()->create(['name' => 'DW', 'domain' => 'dw.com']);
        $item = fn (Source $source, string $url): FeedItem => FeedItem::create([
            'source_id' => $source->id, 'url' => $url, 'url_hash' => sha1($url), 'title' => 'Sayfa', 'search_text' => ' sayfa ', 'published_at' => now(),
        ]);
        $stock = $item($yenisafak, 'https://www.yenisafak.com/ekonomi/hisse/ahlatci-dogalgaz');
        $standings = $item($yenisafak, 'https://www.yenisafak.com/spor/futbol/sampiyonlar-ligi/puan-durumu');
        $calculator = $item($sabah, 'https://www.sabah.com.tr/ortaokul-8-sinif-takdir-tesekkur-hesaplama');
        $section = $item($dw, 'https://www.dw.com/tr/g%C3%BCndem');
        $news = $item($yenisafak, 'https://www.yenisafak.com/ekonomi/altin-fiyatlari-yukseldi-4881790');
        $dwNews = $item($dw, 'https://www.dw.com/tr/secim-sonuclari/a-80181626');
        $sabahNews = $item($sabah, 'https://www.sabah.com.tr/yasam/sans-topu-sonuclari-9-aralik-2026-7718854');
        $file = fn (Source $source, string $url): SitemapFile => SitemapFile::forceCreate(['source_id' => $source->id, 'url' => $url, 'url_hash' => sha1($url), 'depth' => 1]);
        $stockFile = $file($yenisafak, 'https://www.yenisafak.com/sitemap/economy');
        $newsFile = $file($yenisafak, 'https://www.yenisafak.com/sitemap/news-sitemap');
        $trackerStock = Article::factory()->create(['url' => $stock->url, 'url_hash' => sha1($stock->url)]);
        $trackerNews = Article::factory()->create(['url' => $news->url, 'url_hash' => sha1($news->url)]);
        $saved = ArchiveSearch::factory()->create(['results' => [
            ['title' => 'Hisse', 'url' => $stock->url, 'source_name' => 'Yeni Şafak', 'published_at' => now()->toIso8601String()],
            ['title' => 'Altın', 'url' => $news->url, 'source_name' => 'Yeni Şafak', 'published_at' => now()->toIso8601String()],
        ]]);

        (require database_path('migrations/2026_12_10_150000_drop_non_news_pages_from_the_index.php'))->up();

        foreach ([$stock, $standings, $calculator, $section, $stockFile, $trackerStock] as $dropped) {
            $this->assertModelMissing($dropped);
        }
        foreach ([$news, $dwNews, $sabahNews, $newsFile, $trackerNews] as $kept) {
            $this->assertModelExists($kept);
        }
        $this->assertSame([$news->url], array_column($saved->fresh()->results, 'url'));
    }

    #[DataProvider('periodCases')]
    public function test_reads_the_month_a_sitemap_covers_from_its_url(string $url, ?string $expected): void
    {
        $this->assertSame($expected, SitemapArchive::period($url)?->toDateString());
    }

    public function test_titles_are_guessed_from_the_slug_without_ids(): void
    {
        $this->assertSame('Irakta gta 6 oyunu yasaklandi', SitemapArchive::slugTitle('https://www.trthaber.com/haber/dunya/irakta-gta-6-oyunu-yasaklandi-965999.html'));
        $this->assertSame('Özgür özel ile görüşen dem parti', SitemapArchive::slugTitle('https://www.dw.com/tr/%C3%B6zg%C3%BCr-%C3%B6zel-ile-g%C3%B6r%C3%BC%C5%9Fen-dem-parti/a-80181626'));
    }

    public function test_sources_added_with_www_are_stored_bare_and_own_both_hosts(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('admin.sources.store'), ['name' => 'Çorum Haber', 'domain' => 'WWW.corumhaber.net'])->assertRedirect();

        $source = Source::sole();
        $this->assertSame('corumhaber.net', $source->domain);
        $this->assertTrue($source->ownsUrl('https://www.corumhaber.net/haber/1'));
        $this->assertTrue($source->ownsUrl('https://corumhaber.net/haber/1'));
        $this->assertTrue((new Source(['domain' => 'www.corumhaber.net']))->ownsUrl('https://corumhaber.net/haber/1'));

        $this->actingAs($admin)->post(route('admin.sources.store'), ['name' => 'Kopya', 'domain' => 'www.corumhaber.net'])->assertSessionHasErrors('domain');
    }

    public function test_admin_sets_a_sitemap_address_when_adding_a_source(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->post(route('admin.sources.store'), [
            'name' => 'Örnek', 'domain' => 'ornek.com', 'sitemap_url' => 'https://ornek.com/tr/sitemap.xml',
        ])->assertRedirect();

        $this->assertSame('https://ornek.com/tr/sitemap.xml', Source::sole()->sitemap_url);
        $this->actingAs($admin)->get(route('admin.sources.index'))->assertOk()->assertSee('Henüz taranmadı');
    }

    private function fakeAhaber(): void
    {
        Http::fake([
            'www.ahaber.com.tr/robots.txt' => Http::response("User-agent: *\nSitemap: https://www.ahaber.com.tr/sitemap/index.xml\n"),
            'www.ahaber.com.tr/sitemap/index.xml' => Http::response($this->index([
                'https://www.ahaber.com.tr/sitemap/post.xml',
                'https://www.ahaber.com.tr/sitemap/tags.xml',
            ])),
            'www.ahaber.com.tr/sitemap/post.xml' => Http::response($this->index([
                'https://www.ahaber.com.tr/sitemaparchives/post/2026-12.xml',
                'https://www.ahaber.com.tr/sitemaparchives/post/2025-10.xml',
                'https://www.ahaber.com.tr/sitemaparchives/post/2011-3.xml',
            ])),
            'www.ahaber.com.tr/sitemaparchives/post/2025-10.xml' => Http::response($this->urlset([
                ['https://www.ahaber.com.tr/gundem/corum-belediye-baskani-halil-ibrahim-asgin-konustu-123456', '2025-10-14T10:00:00+03:00'],
                ['https://www.ahaber.com.tr/spor/futbol-sonuclari', '2025-10-15T10:00:00+03:00'],
            ])),
            'www.ahaber.com.tr/sitemaparchives/post/2026-12.xml' => Http::response($this->urlset([])),
        ]);
    }

    /**
     * @param  list<string>  $urls
     */
    private function index(array $urls): string
    {
        $xml = '<?xml version="1.0"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($urls as $url) {
            $xml .= "<sitemap><loc>{$url}</loc></sitemap>";
        }

        return $xml.'</sitemapindex>';
    }

    /**
     * @param  list<array{0: string, 1: string}>  $entries
     */
    private function urlset(array $entries): string
    {
        $xml = '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

        foreach ($entries as [$url, $lastmod]) {
            $xml .= "<url><loc>{$url}</loc><lastmod>{$lastmod}</lastmod></url>";
        }

        return $xml.'</urlset>';
    }
}
