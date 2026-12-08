<?php

namespace Tests\Feature;

use App\Jobs\RunTracker;
use App\Models\Tracker;
use App\Notifications\NewArticlesFound;
use App\Services\NewsSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_first_run_looks_back_a_week_and_later_runs_a_day(): void
    {
        Notification::fake();
        $this->freezeTime();
        $tracker = Tracker::factory()->create();
        $windows = [];
        $this->mock(NewsSearch::class, function (MockInterface $mock) use (&$windows): void {
            $mock->shouldReceive('search')->andReturnUsing(function (string $query, $since) use (&$windows) {
                $windows[] = (int) round($since->diffInHours(now()));

                return collect();
            });
        });

        (new RunTracker($tracker))->handle(app(NewsSearch::class));
        (new RunTracker($tracker->fresh()))->handle(app(NewsSearch::class));

        $this->assertSame([168, 24], $windows);
    }

    public function test_does_not_email_when_notifications_are_off(): void
    {
        Notification::fake();
        $tracker = Tracker::factory()->create(['email_notifications' => false]);
        $this->fakeSearchResults(['https://a.test/1']);

        (new RunTracker($tracker))->handle(app(NewsSearch::class));

        $this->assertSame(1, $tracker->articles()->count());
        Notification::assertNothingSent();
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

        $this->mock(NewsSearch::class, fn (MockInterface $mock) => $mock->shouldReceive('search')->andReturn($items));
    }
}
