<?php

namespace Tests\Feature;

use App\Models\FeedItem;
use App\Models\Source;
use App\Services\NewsSearch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NewsSearchTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function matchCases(): array
    {
        return [
            'all words present' => ['merkez bankası faiz', 'Merkez Bankası faiz kararını açıkladı', true],
            'missing word' => ['merkez bankası faiz', 'Merkez Bankası enflasyon raporu', false],
            'turkish case and diacritics' => ['İSTANBUL ŞİRKET', 'istanbul şirketleri büyüdü', true],
            'quoted phrase in order' => ['"yapay zeka yasası"', 'AB yapay zeka yasası onaylandı', true],
            'quoted phrase out of order' => ['"yapay zeka yasası"', 'Yasası çıkan yapay zeka', false],
            'html is ignored' => ['enerji', '<p>Yenilenebilir <b>enerji</b></p>', true],
            'empty query never matches' => ['   ', 'anything', false],
        ];
    }

    #[DataProvider('matchCases')]
    public function test_matches_query_against_text(string $query, string $text, bool $expected): void
    {
        $this->assertSame($expected, NewsSearch::matches($query, $text));
    }

    public function test_an_open_ended_search_asks_bing_only_when_told_to(): void
    {
        Source::factory()->create(['name' => 'AA', 'domain' => 'aa.com.tr', 'feed_url' => null]);
        $link = 'http://www.bing.com/news/apiclick.aspx?url='.rawurlencode('https://www.aa.com.tr/faiz').'&amp;mkt=tr-tr';
        Http::fake(['www.bing.com/*' => Http::response('<?xml version="1.0"?><rss><channel><item><title>Faiz kararı açıklandı</title>'
            ."<link>{$link}</link><description>Faiz</description><pubDate>".now()->subHour()->toRfc2822String().'</pubDate></item></channel></rss>')]);

        $this->assertSame([], app(NewsSearch::class)->search('faiz', now()->subDay())->all());
        $results = app(NewsSearch::class)->search('faiz', now()->subDay(), includeBing: true);

        $this->assertSame(['https://www.aa.com.tr/faiz'], $results->pluck('url')->all());
        Http::assertSentCount(1);
    }

    public function test_bing_leaves_no_gap_below_where_a_full_index_list_stops(): void
    {
        $source = Source::factory()->create(['name' => 'AA', 'domain' => 'aa.com.tr', 'feed_url' => null]);
        $rows = array_map(fn (int $i): array => [
            'source_id' => $source->id, 'title' => "Faiz haberi {$i}", 'url' => "https://www.aa.com.tr/faiz-{$i}", 'url_hash' => sha1("https://www.aa.com.tr/faiz-{$i}"),
            'search_text' => ' faiz haberi ', 'published_at' => CarbonImmutable::parse('2024-01-31 12:00')->subMinutes($i), 'needs_details' => false, 'date_is_estimate' => false,
        ], range(1, NewsSearch::MAX_INDEX_RESULTS + 5));
        foreach (array_chunk($rows, 500) as $chunk) {
            FeedItem::insert($chunk);
        }
        $item = fn (string $url, string $date): string => '<item><title>Faiz kararı</title><link>http://www.bing.com/news/apiclick.aspx?url='.rawurlencode($url)
            .'&amp;mkt=tr-tr</link><description>Faiz</description><pubDate>'.$date.'</pubDate></item>';
        Http::fake(['www.bing.com/*' => Http::response('<?xml version="1.0"?><rss><channel>'
            .$item('https://www.aa.com.tr/bing-yeni', 'Wed, 31 Jan 2024 13:00:00 GMT').$item('https://www.aa.com.tr/bing-eski', 'Tue, 02 Jan 2024 10:00:00 GMT').'</channel></rss>')]);

        $urls = app(NewsSearch::class)->search('faiz', CarbonImmutable::parse('2024-01-01'), CarbonImmutable::parse('2024-01-31 23:59'))->pluck('url');

        $this->assertContains('https://www.aa.com.tr/bing-yeni', $urls);
        $this->assertNotContains('https://www.aa.com.tr/bing-eski', $urls);
    }

    public function test_search_returns_matching_feed_articles_within_the_range(): void
    {
        Source::factory()->create(['name' => 'DW', 'domain' => 'dw.com', 'feed_url' => 'https://rss.dw.com/feed']);

        $recent = now()->subHour()->toRfc2822String();
        $old = now()->subDays(5)->toRfc2822String();

        Http::fake([
            'rss.dw.com/*' => Http::response($this->rss([
                ['Faiz artışı Avrupa yı vurdu', 'https://www.dw.com/faiz-2', $recent],
                ['Eski faiz haberi', 'https://www.dw.com/eski', $old],
                ['Futbol sonuçları', 'https://www.dw.com/futbol', $recent],
            ])),
        ]);

        app(NewsSearch::class)->ingestFeeds();
        $results = app(NewsSearch::class)->search('faiz', now()->subDay());

        $this->assertSame(['https://www.dw.com/faiz-2'], $results->pluck('url')->all());
        $this->assertSame('DW', $results->first()['source_name']);
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'bing.com'));
    }

    public function test_ingest_stores_each_feed_article_once_and_indexes_its_summary(): void
    {
        Source::factory()->create(['name' => 'DW', 'domain' => 'dw.com', 'feed_url' => 'https://rss.dw.com/feed']);
        $recent = now()->subHour()->toRfc2822String();

        Http::fake(['rss.dw.com/*' => Http::response(
            '<?xml version="1.0"?><rss version="2.0"><channel><title>t</title><item><title>Cumhurbaşkanı Erdoğan konuştu</title>'
            .'<link>https://www.dw.com/erdogan</link><pubDate>'.$recent.'</pubDate>'
            .'<description>&lt;p&gt;Recep Tayyip Erdoğan Ankara&#039;da açıklama yaptı&lt;/p&gt;</description></item></channel></rss>',
        )]);

        $this->assertSame(1, app(NewsSearch::class)->ingestFeeds());
        $this->assertSame(0, app(NewsSearch::class)->ingestFeeds());

        $search = app(NewsSearch::class);
        $this->assertSame(['https://www.dw.com/erdogan'], $search->search('"recep tayyip erdoğan"', now()->subDay())->pluck('url')->all());
        $this->assertCount(0, $search->search('emre', now()->subDay()));
    }

    public function test_reads_an_atom_feed_dated_in_turkish(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 10:00:00'));
        Source::factory()->create(['domain' => 'tcmb.gov.tr', 'feed_url' => 'https://www.tcmb.gov.tr/rss']);

        Http::fake(['www.tcmb.gov.tr/*' => Http::response(
            '<?xml version="1.0" encoding="UTF-8"?><feed xmlns="http://www.w3.org/2005/Atom"><entry>'
            .'<title type="text"><![CDATA[Para Politikası Kurulu Toplantı Özeti Hakkında Basın Duyurusu]]></title>'
            .'<link rel="alternate" type="text/html" href="https://www.tcmb.gov.tr/duyurular/basin/2026/duy2026-50"></link>'
            .'<published>10 Ara 2026 14:00:00</published></entry></feed>',
        )]);

        $this->assertSame(1, app(NewsSearch::class)->ingestFeeds());

        $this->assertSame('2026-12-10 14:00:00', FeedItem::sole()->published_at->format('Y-m-d H:i:s'));
    }

    public function test_local_time_mislabelled_as_gmt_is_read_as_app_time(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-09 15:30:00', 'UTC'));
        Source::factory()->create(['domain' => 'cnnturk.com', 'feed_url' => 'https://www.cnnturk.com/feed']);

        Http::fake(['www.cnnturk.com/*' => Http::response($this->rss([
            ['Faiz kararı', 'https://www.cnnturk.com/faiz', 'Wed, 09 Dec 2026 18:11:40 GMT'],
            ['Eski faiz haberi', 'https://www.cnnturk.com/eski', 'Wed, 09 Dec 2026 12:00:00 GMT'],
        ]))]);

        app(NewsSearch::class)->ingestFeeds();
        $results = app(NewsSearch::class)->search('faiz', now()->subDay());

        $this->assertSame('2026-12-09 15:11:40', $results->firstWhere('url', 'https://www.cnnturk.com/faiz')['published_at']->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-09 12:00:00', $results->firstWhere('url', 'https://www.cnnturk.com/eski')['published_at']->utc()->format('Y-m-d H:i:s'));
    }

    public function test_search_survives_failing_feeds(): void
    {
        Source::factory()->create(['domain' => 'dw.com', 'feed_url' => 'https://rss.dw.com/feed']);

        Http::fake([
            'rss.dw.com/*' => Http::response('', 500),
        ]);

        $this->assertSame(0, app(NewsSearch::class)->ingestFeeds());
        $this->assertCount(0, app(NewsSearch::class)->search('faiz', now()->subDay()));
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string}>  $items
     */
    private function rss(array $items): string
    {
        $xml = '';

        foreach ($items as $item) {
            $xml .= '<item><title>'.htmlspecialchars($item[0]).'</title><link>'.$item[1].'</link><pubDate>'.$item[2].'</pubDate></item>';
        }

        return '<?xml version="1.0"?><rss version="2.0"><channel><title>t</title>'.$xml.'</channel></rss>';
    }
}
