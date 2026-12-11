<?php

namespace Tests\Feature;

use App\Jobs\RunTracker;
use App\Models\FeedItem;
use App\Models\Source;
use App\Models\Tracker;
use App\Notifications\NewArticlesFound;
use App\Services\NewsSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Tests\TestCase;

class RunTrackerTest extends TestCase
{
    use RefreshDatabase;

    public function test_stores_new_articles_and_emails_the_user_once(): void
    {
        Notification::fake();
        $tracker = Tracker::factory()->create(['query' => 'faiz']);
        $this->fakeSearchResults(['https://a.test/1', 'https://a.test/2']);

        (new RunTracker($tracker))->handle(app(NewsSearch::class));
        (new RunTracker($tracker->fresh()))->handle(app(NewsSearch::class));

        $this->assertSame(2, $tracker->articles()->count());
        $this->assertNotNull($tracker->fresh()->last_run_at);
        Notification::assertSentToTimes($tracker->user, NewArticlesFound::class, 1);
        Notification::assertSentTo($tracker->user, fn (NewArticlesFound $n): bool => $n->articles->count() === 2);
    }

    public function test_first_run_looks_back_a_week_with_bing_and_later_runs_a_day_without(): void
    {
        Notification::fake();
        $this->freezeTime();
        $tracker = Tracker::factory()->create();
        $windows = [];
        $this->mock(NewsSearch::class, function (MockInterface $mock) use (&$windows): void {
            $mock->shouldReceive('search')->andReturnUsing(function (string $query, $since, $until = null, bool $includeBing = false) use (&$windows) {
                $windows[] = [(int) round($since->diffInHours(now())), $includeBing];

                return collect();
            });
            $mock->shouldReceive('withDetails')->andReturnArg(0);
        });

        (new RunTracker($tracker))->handle(app(NewsSearch::class));
        (new RunTracker($tracker->fresh()))->handle(app(NewsSearch::class));

        $this->assertSame([[168, true], [24, false]], $windows);
    }

    public function test_does_not_email_when_notifications_are_off(): void
    {
        Notification::fake();
        $tracker = Tracker::factory()->withoutEmails()->create();
        $this->fakeSearchResults(['https://a.test/1']);

        (new RunTracker($tracker))->handle(app(NewsSearch::class));

        $this->assertSame(1, $tracker->articles()->count());
        Notification::assertNothingSent();
    }

    public function test_articles_get_their_page_title_before_they_are_stored_and_emailed(): void
    {
        Notification::fake();
        $tracker = Tracker::factory()->create(['query' => 'merkez bankası']);
        $urls = $this->unreadSitemapItems(25);
        Http::fake(['www.sozcu.com.tr/*' => fn ($request) => Http::response(
            '<html><head><title>Merkez Bankası faizi sabit tuttu '.substr($request->url(), -2).' - Sözcü</title></head></html>',
        )]);

        (new RunTracker($tracker))->handle(app(NewsSearch::class));

        $titles = $tracker->articles()->pluck('title');
        $this->assertCount(25, $titles);
        $this->assertSame([], $titles->reject(fn (string $title): bool => str_starts_with($title, 'Merkez Bankası faizi sabit tuttu'))->all());
        $this->assertSame(0, FeedItem::whereIn('url', $urls)->where('needs_details', true)->count());
        Notification::assertSentTo($tracker->user, fn (NewArticlesFound $n): bool => $n->articles->every(fn ($article): bool => str_starts_with($article->title, 'Merkez Bankası')));
    }

    public function test_articles_whose_page_cannot_be_read_wait_for_the_next_run(): void
    {
        Notification::fake();
        $tracker = Tracker::factory()->create(['query' => 'merkez bankası']);
        $this->unreadSitemapItems(1);
        $isReachable = false;
        Http::fake(['www.sozcu.com.tr/*' => function () use (&$isReachable) {
            return $isReachable
                ? Http::response('<html><head><title>Merkez Bankası faizi sabit tuttu</title></head></html>')
                : throw new ConnectionException('timeout');
        }]);

        (new RunTracker($tracker))->handle(app(NewsSearch::class));

        $this->assertSame(0, $tracker->articles()->count());
        Notification::assertNothingSent();

        $isReachable = true;
        (new RunTracker($tracker->fresh()))->handle(app(NewsSearch::class));

        $this->assertSame(['Merkez Bankası faizi sabit tuttu'], $tracker->articles()->pluck('title')->all());
    }

    public function test_more_pages_than_one_run_reads_are_read_in_a_follow_up_run_a_minute_later(): void
    {
        Notification::fake();
        $tracker = Tracker::factory()->create(['query' => 'merkez bankası', 'next_run_at' => now()->addHour()]);
        $this->unreadSitemapItems(120);
        Http::fake(['www.sozcu.com.tr/*' => Http::response('<html><head><title>Merkez Bankası faizi sabit tuttu</title></head></html>')]);

        (new RunTracker($tracker))->handle(app(NewsSearch::class));

        $tracker->refresh();
        $this->assertSame(100, $tracker->articles()->count());
        $this->assertNull($tracker->last_run_at);
        $this->assertTrue(Tracker::due()->whereKey($tracker->id)->exists());

        (new RunTracker($tracker))->handle(app(NewsSearch::class));

        $tracker->refresh();
        $this->assertSame(120, $tracker->articles()->count());
        $this->assertNotNull($tracker->last_run_at);
    }

    public function test_articles_whose_page_shows_an_older_date_are_not_stored(): void
    {
        Notification::fake();
        $tracker = Tracker::factory()->create(['query' => 'merkez bankası', 'last_run_at' => now()->subHour()]);
        $this->unreadSitemapItems(21);
        Http::fake(['www.sozcu.com.tr/*' => Http::response(
            '<html><head><title>Merkez Bankası faizi sabit tuttu</title><meta property="article:published_time" content="'.now()->subMonths(3)->toIso8601String().'"></head></html>',
        )]);

        (new RunTracker($tracker))->handle(app(NewsSearch::class));

        $this->assertSame(0, $tracker->articles()->count());
        Notification::assertNothingSent();
    }

    public function test_migration_points_google_news_links_to_the_article(): void
    {
        $source = Source::factory()->create(['name' => 'Anadolu Ajansı', 'domain' => 'aa.com.tr']);
        $real = 'https://www.aa.com.tr/tr/ekonomi/gumruk-denetimlerinde-yapay-zeka-ve-buyuk-veri-donemi-basliyor-/4147378';
        FeedItem::create([
            'source_id' => $source->id, 'url' => $real, 'url_hash' => sha1($real), 'title' => 'Gümrük denetimlerinde yapay zeka ve büyük veri dönemi başlıyor',
            'search_text' => ' gumruk ', 'published_at' => now(),
        ]);
        $google = fn (string $id): string => "https://news.google.com/rss/articles/{$id}?oc=5";
        $tracker = Tracker::factory()->create();
        $other = Tracker::factory()->create();
        $article = fn (Tracker $tracker, string $url, string $title) => $tracker->articles()->create([
            'title' => $title, 'url' => $url, 'url_hash' => sha1($url), 'source_name' => 'Anadolu Ajansı', 'published_at' => now(),
        ]);
        $linked = $article($tracker, $google('CBMi1'), 'Gümrük denetimlerinde yapay zeka ve büyük veri dönemi başlıyor');
        $unknown = $article($tracker, $google('CBMi2'), 'İndekste olmayan haber');
        $article($other, $real, 'Gümrük denetimlerinde yapay zeka ve büyük veri dönemi başlıyor');
        $duplicate = $article($other, $google('CBMi3'), 'Gümrük denetimlerinde yapay zeka ve büyük veri dönemi başlıyor');

        (require database_path('migrations/2026_12_10_160000_point_google_news_links_to_articles.php'))->up();

        $this->assertSame($real, $linked->fresh()->url);
        $this->assertSame(sha1($real), $linked->fresh()->url_hash);
        $this->assertSame($google('CBMi2'), $unknown->fresh()->url);
        $this->assertModelMissing($duplicate);
        $this->assertSame([$real], $other->articles()->pluck('url')->all());
    }

    public function test_notification_mail_lists_article_links(): void
    {
        $tracker = Tracker::factory()->create(['query' => 'faiz']);
        $article = $tracker->articles()->create([
            'title' => 'Faiz kararı', 'url' => 'https://a.test/x', 'url_hash' => sha1('https://a.test/x'),
            'source_name' => 'AA', 'published_at' => now(),
        ]);

        $html = (string) (new NewArticlesFound($tracker, collect([$article])))->toMail($tracker->user)->render();

        $this->assertStringContainsString('https://a.test/x', $html);
        $this->assertStringContainsString('Faiz kararı', $html);
    }

    /**
     * Sitemap entries of the last hours whose title still comes from their URL.
     *
     * @return list<string>
     */
    private function unreadSitemapItems(int $count): array
    {
        $source = Source::factory()->create(['name' => 'Sözcü', 'domain' => 'sozcu.com.tr']);

        return collect(range(10, 9 + $count))->map(function (int $n) use ($source): string {
            $url = "https://www.sozcu.com.tr/merkez-bankasi-faizi-sabit-tuttu-p{$n}";
            FeedItem::create([
                'source_id' => $source->id, 'url' => $url, 'url_hash' => sha1($url), 'title' => 'Merkez bankasi faizi sabit tuttu',
                'search_text' => ' merkez bankasi faizi sabit tuttu ', 'published_at' => now()->subMinutes($n), 'needs_details' => true,
            ]);

            return $url;
        })->all();
    }

    /**
     * @param  list<string>  $urls
     */
    private function fakeSearchResults(array $urls): void
    {
        $items = collect($urls)->map(fn (string $url): array => [
            'title' => "Haber {$url}",
            'url' => $url,
            'source_name' => 'AA',
            'published_at' => now()->toImmutable(),
        ]);

        $this->mock(NewsSearch::class, function (MockInterface $mock) use ($items): void {
            $mock->shouldReceive('search')->andReturn($items);
            $mock->shouldReceive('withDetails')->andReturnArg(0);
        });
    }
}
