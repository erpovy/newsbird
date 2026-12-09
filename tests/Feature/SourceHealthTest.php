<?php

namespace Tests\Feature;

use App\Models\Source;
use App\Models\User;
use App\Services\NewsSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SourceHealthTest extends TestCase
{
    use RefreshDatabase;

    private const FEED_WITH_ONE_ITEM = '<?xml version="1.0"?><rss version="2.0"><channel><title>t</title>'
        .'<item><title>Haber</title><link>https://www.dw.com/haber</link><pubDate>%s</pubDate></item></channel></rss>';

    public function test_successful_fetch_records_the_time_and_clears_previous_errors(): void
    {
        $this->freezeSecond();
        $source = $this->feedSource(['feed_failures' => 3, 'feed_error' => 'HTTP 500']);
        Http::fake(['rss.dw.com/*' => Http::response(sprintf(self::FEED_WITH_ONE_ITEM, now()->subHour()->toRfc2822String()))]);

        app(NewsSearch::class)->ingestFeeds();

        $source->refresh();
        $this->assertTrue($source->feed_ok_at->equalTo(now()));
        $this->assertSame(0, $source->feed_failures);
        $this->assertNull($source->feed_error);
        $this->assertTrue($source->isFeedHealthy());
    }

    public function test_http_error_counts_as_a_failure(): void
    {
        $source = $this->feedSource(['feed_failures' => 1]);
        Http::fake(['rss.dw.com/*' => Http::response('', 503)]);

        app(NewsSearch::class)->ingestFeeds();

        $source->refresh();
        $this->assertSame(2, $source->feed_failures);
        $this->assertSame('HTTP 503', $source->feed_error);
        $this->assertNull($source->feed_ok_at);
        $this->assertFalse($source->isFeedHealthy());
    }

    public function test_connection_error_counts_as_a_failure(): void
    {
        $source = $this->feedSource();
        Http::fake(['rss.dw.com/*' => fn () => throw new ConnectionException('cURL error 28: timed out')]);

        app(NewsSearch::class)->ingestFeeds();

        $source->refresh();
        $this->assertSame(1, $source->feed_failures);
        $this->assertStringContainsString('timed out', $source->feed_error);
    }

    public function test_invalid_xml_and_empty_feeds_count_as_failures(): void
    {
        $broken = $this->feedSource();
        $empty = Source::factory()->create(['feed_url' => 'https://empty.example/rss']);
        Http::fake([
            'rss.dw.com/*' => Http::response('not a feed'),
            'empty.example/*' => Http::response('<?xml version="1.0"?><rss version="2.0"><channel><title>t</title></channel></rss>'),
        ]);

        app(NewsSearch::class)->ingestFeeds();

        $this->assertSame('Geçersiz XML', $broken->refresh()->feed_error);
        $this->assertSame('Feed\'de haber yok', $empty->refresh()->feed_error);
        $this->assertSame(1, $empty->feed_failures);
    }

    public function test_admin_sources_page_flags_failing_feeds(): void
    {
        $admin = User::factory()->admin()->create();
        $this->feedSource(['feed_failures' => 4, 'feed_error' => 'HTTP 404']);

        $this->actingAs($admin)->get(route('admin.sources.index'))
            ->assertOk()
            ->assertSee('1 kaynağın RSS feed\'i hata veriyor', false)
            ->assertSee('HTTP 404');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function feedSource(array $attributes = []): Source
    {
        return Source::factory()->create(['domain' => 'dw.com', 'feed_url' => 'https://rss.dw.com/feed', ...$attributes]);
    }
}
