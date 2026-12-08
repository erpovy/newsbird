<?php

namespace Tests\Feature;

use App\Models\Source;
use App\Services\NewsSearch;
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

    public function test_search_combines_google_with_the_feed_index(): void
    {
        Source::factory()->create(['name' => 'AA', 'domain' => 'aa.com.tr', 'feed_url' => null]);
        Source::factory()->create(['name' => 'DW', 'domain' => 'dw.com', 'feed_url' => 'https://rss.dw.com/feed']);

        $recent = now()->subHour()->toRfc2822String();
        $old = now()->subDays(5)->toRfc2822String();

        Http::fake([
            'news.google.com/*' => Http::response($this->rss([
                ['Faiz kararı açıklandı - AA', 'https://www.aa.com.tr/faiz-1', $recent, 'https://www.aa.com.tr'],
                ['Spam site haberi - Spam', 'https://spam.example/faiz', $recent, 'https://spam.example'],
                ['Eski faiz haberi - AA', 'https://www.aa.com.tr/eski', $old, 'https://www.aa.com.tr'],
            ])),
            'rss.dw.com/*' => Http::response($this->rss([
                ['Faiz artışı Avrupa\'yı vurdu', 'https://www.dw.com/faiz-2', $recent],
                ['Futbol sonuçları', 'https://www.dw.com/futbol', $recent],
            ])),
        ]);

        app(NewsSearch::class)->ingestFeeds();
        $results = app(NewsSearch::class)->search('faiz', now()->subDay());

        $this->assertSame(
            ['https://www.aa.com.tr/faiz-1', 'https://www.dw.com/faiz-2'],
            $results->pluck('url')->sort()->values()->all(),
        );
        $this->assertSame('Faiz kararı açıklandı', $results->firstWhere('url', 'https://www.aa.com.tr/faiz-1')['title']);
        $this->assertSame('DW', $results->firstWhere('url', 'https://www.dw.com/faiz-2')['source_name']);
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

        Http::fake(['news.google.com/*' => Http::response('', 500)]);

        $search = app(NewsSearch::class);
        $this->assertSame(['https://www.dw.com/erdogan'], $search->search('"recep tayyip erdoğan"', now()->subDay())->pluck('url')->all());
        $this->assertCount(0, $search->search('emre', now()->subDay()));
    }

    public function test_google_is_left_alone_for_a_while_after_rate_limiting(): void
    {
        Source::factory()->create(['domain' => 'aa.com.tr', 'feed_url' => null]);
        Http::fake(['news.google.com/*' => Http::response('', 429)]);

        app(NewsSearch::class)->search('faiz', now()->subDay());
        app(NewsSearch::class)->search('faiz', now()->subDay());

        Http::assertSentCount(1);
    }

    public function test_plain_word_google_results_must_name_the_query_in_their_title(): void
    {
        Source::factory()->create(['name' => 'AA', 'domain' => 'aa.com.tr', 'feed_url' => null]);
        $recent = now()->subHour()->toRfc2822String();

        Http::fake(fn (Request $request) => Http::response($this->rss(str_contains(urldecode($request->url()), '"recep tayyip erdoğan"')
            ? [['Cumhurbaşkanı Erdoğan konuştu - AA', 'https://www.aa.com.tr/phrase', $recent, 'https://www.aa.com.tr']]
            : [
                ['Recep Tayyip Erdoğan Ankarada - AA', 'https://www.aa.com.tr/title', $recent, 'https://www.aa.com.tr'],
                ['Recep İvedik gişede - AA', 'https://www.aa.com.tr/loose', $recent, 'https://www.aa.com.tr'],
            ])));

        $results = app(NewsSearch::class)->search('recep tayyip erdoğan', now()->subDay());

        $this->assertSame(
            ['https://www.aa.com.tr/phrase', 'https://www.aa.com.tr/title'],
            $results->pluck('url')->sort()->values()->all(),
        );
    }

    public function test_search_survives_failing_feeds(): void
    {
        Source::factory()->create(['domain' => 'dw.com', 'feed_url' => 'https://rss.dw.com/feed']);

        Http::fake([
            'news.google.com/*' => Http::response('not xml', 200),
            'rss.dw.com/*' => Http::response('', 500),
        ]);

        $this->assertSame(0, app(NewsSearch::class)->ingestFeeds());
        $this->assertCount(0, app(NewsSearch::class)->search('faiz', now()->subDay()));
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3?: string}>  $items
     */
    private function rss(array $items): string
    {
        $xml = '';

        foreach ($items as $item) {
            $source = isset($item[3]) ? '<source url="'.$item[3].'">'.explode(' - ', $item[0])[1].'</source>' : '';
            $xml .= '<item><title>'.htmlspecialchars($item[0]).'</title><link>'.$item[1].'</link><pubDate>'.$item[2].'</pubDate>'.$source.'</item>';
        }

        return '<?xml version="1.0"?><rss version="2.0"><channel><title>t</title>'.$xml.'</channel></rss>';
    }
}
