<?php

namespace Tests\Feature;

use App\Jobs\FillArchiveSearchDetails;
use App\Models\ArchiveSearch;
use App\Models\FeedItem;
use App\Models\Source;
use App\Services\NewsSearch;
use App\Services\SitemapArchive;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ArchiveDateAccuracyTest extends TestCase
{
    use RefreshDatabase;

    private const MONTH_FILE = 'https://www.sabah.com.tr/sitemaparchives/post/2026-10-1.xml';

    private const EDITED_LATER = 'https://www.sabah.com.tr/yasam/gulsah-ne-kadar-kazandi-7689703';

    private const IN_MONTH = 'https://www.sabah.com.tr/ekonomi/sanayinin-ikiz-donusumu-7691268';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-09 12:00:00');
    }

    public function test_an_entry_edited_after_its_month_is_dated_within_that_month_and_marked_as_an_estimate(): void
    {
        $this->crawlMonthFile();

        $edited = FeedItem::where('url', self::EDITED_LATER)->sole();
        $this->assertSame('2026-10-31', $edited->published_at->toDateString());
        $this->assertTrue($edited->date_is_estimate);
        $this->assertTrue($edited->needs_details);

        $inMonth = FeedItem::where('url', self::IN_MONTH)->sole();
        $this->assertSame('2026-10-29 07:01:18', $inMonth->published_at->toDateTimeString());
        $this->assertFalse($inMonth->date_is_estimate);
    }

    public function test_reading_a_file_again_corrects_dates_of_entries_whose_page_was_not_read_yet(): void
    {
        $source = Source::factory()->create(['domain' => 'sabah.com.tr']);
        $stale = $this->item($source, self::EDITED_LATER, '2026-12-04 14:23:11', needsDetails: true);
        $read = $this->item($source, self::IN_MONTH, '2026-10-29 07:00:00', needsDetails: false);

        $this->crawlMonthFile($source);

        $this->assertSame('2026-10-31', $stale->fresh()->published_at->toDateString());
        $this->assertTrue($stale->fresh()->date_is_estimate);
        $this->assertSame('2026-10-29 07:00:00', $read->fresh()->published_at->toDateTimeString());
    }

    public function test_estimated_dates_are_replaced_by_the_date_on_the_article_page_in_the_background(): void
    {
        $source = Source::factory()->create(['name' => 'Sabah', 'domain' => 'sabah.com.tr']);
        $estimated = $this->item($source, self::EDITED_LATER, '2026-10-31 23:59:59', needsDetails: true, isEstimate: true);
        Http::fake(['www.sabah.com.tr/*' => Http::response(
            '<html><head><title>Gülşah ne kadar kazandı? - Sabah</title><meta property="article:published_time" content="2026-10-28T06:20:00+03:00"></head></html>',
        )]);

        $this->artisan('archive:fill-dates')->assertSuccessful();

        $estimated->refresh();
        $this->assertSame('2026-10-28 06:20:00', $estimated->published_at->toDateTimeString());
        $this->assertSame('Gülşah ne kadar kazandı?', $estimated->title);
        $this->assertFalse($estimated->date_is_estimate);
        $this->assertFalse($estimated->needs_details);
    }

    public function test_an_estimate_without_a_date_on_its_page_is_not_read_again(): void
    {
        $source = Source::factory()->create(['domain' => 'sabah.com.tr']);
        $estimated = $this->item($source, self::EDITED_LATER, '2026-10-31 23:59:59', needsDetails: true, isEstimate: true);
        Http::fake(['www.sabah.com.tr/*' => Http::response('<html><head><title>Gülşah</title></head></html>')]);

        $this->artisan('archive:fill-dates')->assertSuccessful();
        $this->artisan('archive:fill-dates')->assertSuccessful();

        Http::assertSentCount(1);
        $this->assertTrue($estimated->fresh()->date_is_estimate);
        $this->assertFalse($estimated->fresh()->needs_details);
        $this->assertSame('2026-10-31', $estimated->fresh()->published_at->toDateString());
    }

    public function test_saved_search_drops_results_whose_real_date_is_outside_its_range(): void
    {
        $source = Source::factory()->create(['name' => 'Sabah', 'domain' => 'sabah.com.tr']);
        $this->item($source, self::EDITED_LATER, '2026-10-31 23:59:59', needsDetails: true, isEstimate: true);
        $this->item($source, self::IN_MONTH, '2026-10-29 07:01:18', needsDetails: true);
        Http::fake([
            self::EDITED_LATER => Http::response('<html><head><title>A</title><meta property="article:published_time" content="2026-09-30T22:00:00+03:00"></head></html>'),
            self::IN_MONTH => Http::response('<html><head><title>B</title><meta property="article:published_time" content="2026-10-29T07:01:18+03:00"></head></html>'),
        ]);
        $saved = ArchiveSearch::factory()->create([
            'from_date' => '2026-10-01',
            'to_date' => '2026-10-31',
            'results' => collect([self::EDITED_LATER, self::IN_MONTH])->map(fn (string $url): array => [
                'title' => 'Tahmini', 'url' => $url, 'source_name' => 'Sabah', 'published_at' => '2026-10-31T23:59:59+03:00',
            ])->all(),
        ]);

        (new FillArchiveSearchDetails($saved))->handle(app(SitemapArchive::class));

        $this->assertSame([self::IN_MONTH], array_column($saved->fresh()->results, 'url'));
    }

    public function test_a_saved_search_larger_than_one_run_queues_the_next_run(): void
    {
        Queue::fake();
        $saved = $this->searchWithUnreadPages(FillArchiveSearchDetails::PAGES_PER_RUN + 1);
        Http::fake(['www.sabah.com.tr/*' => Http::response('<html><head><title>Gerçek başlık</title><meta property="article:published_time" content="2026-10-15T10:00:00+03:00"></head></html>')]);

        (new FillArchiveSearchDetails($saved))->handle(app(SitemapArchive::class));

        $this->assertSame(1, FeedItem::where('needs_details', true)->count());
        $this->assertSame(FillArchiveSearchDetails::PAGES_PER_RUN, collect($saved->fresh()->results)->where('title', 'Gerçek başlık')->count());
        Queue::assertPushed(FillArchiveSearchDetails::class, fn (FillArchiveSearchDetails $job): bool => $job->archiveSearch->is($saved));
    }

    public function test_a_run_that_reads_no_page_does_not_queue_another(): void
    {
        Queue::fake();
        $saved = $this->searchWithUnreadPages(3);
        Http::fake(fn () => throw new ConnectionException('Site erişilemiyor'));

        (new FillArchiveSearchDetails($saved))->handle(app(SitemapArchive::class));

        $this->assertSame(3, FeedItem::where('needs_details', true)->count());
        Queue::assertNothingPushed();
    }

    public function test_trackers_do_not_get_entries_whose_date_is_only_an_estimate(): void
    {
        $source = Source::factory()->create(['domain' => 'sabah.com.tr']);
        $this->item($source, self::EDITED_LATER, now()->toDateTimeString(), needsDetails: true, isEstimate: true);
        $this->item($source, self::IN_MONTH, now()->subHour()->toDateTimeString(), needsDetails: false);
        Http::fake();

        $found = app(NewsSearch::class)->search('tahmini', now()->subHours(6));

        $this->assertSame([self::IN_MONTH], $found->pluck('url')->all());
    }

    public function test_a_file_without_a_month_does_not_overwrite_an_estimate_with_an_edit_date(): void
    {
        $source = Source::factory()->create(['domain' => 'sabah.com.tr', 'sitemap_url' => 'https://www.sabah.com.tr/sitemap/latest.xml']);
        $estimated = $this->item($source, self::EDITED_LATER, '2026-10-31 23:59:59', needsDetails: true, isEstimate: true);
        Http::fake(['www.sabah.com.tr/sitemap/latest.xml' => Http::response(
            '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<url><loc>'.self::EDITED_LATER.'</loc><lastmod>2026-12-04T14:23:11+03:00</lastmod></url></urlset>',
        )]);

        app(SitemapArchive::class)->crawl(5);

        $this->assertSame('2026-10-31 23:59:59', $estimated->fresh()->published_at->toDateTimeString());
        $this->assertTrue($estimated->fresh()->date_is_estimate);
    }

    private function crawlMonthFile(?Source $source = null): void
    {
        $source ??= Source::factory()->create(['domain' => 'sabah.com.tr']);
        $source->update(['sitemap_url' => self::MONTH_FILE]);
        Http::fake([self::MONTH_FILE => Http::response(
            '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<url><loc>'.self::EDITED_LATER.'</loc><lastmod>2026-12-04T14:23:11+03:00</lastmod></url>'
            .'<url><loc>'.self::IN_MONTH.'</loc><lastmod>2026-10-29T07:01:18+03:00</lastmod></url>'
            .'</urlset>',
        )]);

        app(SitemapArchive::class)->crawl(5);
    }

    private function searchWithUnreadPages(int $count): ArchiveSearch
    {
        $source = Source::factory()->create(['name' => 'Sabah', 'domain' => 'sabah.com.tr']);
        $urls = array_map(fn (int $i): string => "https://www.sabah.com.tr/gundem/haber-{$i}", range(1, $count));

        foreach ($urls as $url) {
            $this->item($source, $url, '2026-10-15 10:00:00', needsDetails: true);
        }

        return ArchiveSearch::factory()->create([
            'from_date' => '2026-10-01',
            'to_date' => '2026-10-31',
            'results' => array_map(fn (string $url): array => ['title' => 'Tahmini', 'url' => $url, 'source_name' => 'Sabah', 'published_at' => '2026-10-15T10:00:00+03:00'], $urls),
        ]);
    }

    private function item(Source $source, string $url, string $publishedAt, bool $needsDetails, bool $isEstimate = false): FeedItem
    {
        return FeedItem::forceCreate([
            'source_id' => $source->id, 'url' => $url, 'url_hash' => sha1($url), 'title' => 'Tahmini', 'search_text' => ' tahmini ',
            'published_at' => $publishedAt, 'needs_details' => $needsDetails, 'date_is_estimate' => $isEstimate, 'created_at' => now(),
        ]);
    }
}
