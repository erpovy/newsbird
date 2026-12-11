<?php

namespace Tests\Feature;

use App\Models\ArchiveSearch;
use App\Models\FeedItem;
use App\Models\Plan;
use App\Models\Source;
use App\Models\User;
use App\Services\NewsSearch;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArchiveSearchTest extends TestCase
{
    use RefreshDatabase;

    private function userOnPlan(bool $hasArchiveSearch): User
    {
        return User::factory()->create(['plan_id' => Plan::factory()->create(['price_monthly' => 14900, 'has_archive_search' => $hasArchiveSearch])->id]);
    }

    public function test_plans_without_archive_search_see_the_upsell_and_trigger_no_search(): void
    {
        Http::fake();

        $this->actingAs($this->userOnPlan(false))
            ->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-01-01', 'to' => '2024-01-31']))
            ->assertOk()
            ->assertSee('Planları incele');

        Http::assertNothingSent();
    }

    public function test_premium_users_get_articles_within_the_date_range(): void
    {
        $this->ingest([
            ['Ocak faiz kararı', 'https://www.aa.com.tr/ocak', 'Mon, 15 Jan 2024 10:00:00 +0300'],
            ['Şubat faiz kararı', 'https://www.aa.com.tr/subat', 'Thu, 15 Feb 2024 10:00:00 +0300'],
        ]);
        Http::fake(['www.bing.com/*' => Http::response('', 500)]);

        $this->actingAs($this->userOnPlan(true))
            ->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-01-01', 'to' => '2024-01-31']))
            ->assertOk()
            ->assertSee('Ocak faiz kararı')
            ->assertDontSee('Şubat faiz kararı');

        // Faking Bing resets the recorder: the search itself makes only the Bing request.
        Http::assertSentCount(1);
    }

    public function test_search_cut_at_the_result_limit_says_so_and_shows_the_oldest_date(): void
    {
        $source = Source::factory()->create(['name' => 'AA', 'domain' => 'aa.com.tr']);
        $start = CarbonImmutable::parse('2024-01-01 00:00:00');
        $rows = [];

        foreach (range(1, NewsSearch::MAX_INDEX_RESULTS + 1) as $i) {
            $url = "https://www.aa.com.tr/faiz-{$i}";
            $rows[] = ['source_id' => $source->id, 'title' => "Faiz {$i}", 'url' => $url, 'url_hash' => sha1($url),
                'search_text' => NewsSearch::indexText("Faiz {$i}"), 'published_at' => $start->addMinutes($i), 'created_at' => now()];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            FeedItem::insert($chunk);
        }

        Http::fake(['www.bing.com/*' => Http::response('', 500)]);

        $this->actingAs($this->userOnPlan(true))
            ->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-01-01', 'to' => '2024-01-31']))
            ->assertOk()
            ->assertSee('En yeni 2.000 haber gösteriliyor')
            ->assertSee('01.01.2024 00:02');

        $this->assertTrue(ArchiveSearch::sole()->is_truncated);
    }

    public function test_search_under_the_result_limit_shows_no_cut_notice(): void
    {
        $this->ingest([['Ocak faiz kararı', 'https://www.aa.com.tr/ocak', 'Mon, 15 Jan 2024 10:00:00 +0300']]);
        Http::fake(['www.bing.com/*' => Http::response('', 500)]);

        $this->actingAs($this->userOnPlan(true))
            ->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-01-01', 'to' => '2024-01-31']))
            ->assertOk()
            ->assertDontSee('haber gösteriliyor');

        $this->assertFalse(ArchiveSearch::sole()->is_truncated);
    }

    public function test_a_saved_search_older_than_a_day_is_run_again_when_opened(): void
    {
        $this->ingest([['Faiz kararı açıklandı', 'https://www.aa.com.tr/faiz-yeni', 'Mon, 15 Jan 2024 10:00:00 GMT']]);
        Http::fake(['www.bing.com/*' => Http::response('<?xml version="1.0"?><rss><channel></channel></rss>')]);
        $user = $this->userOnPlan(true);
        $old = ['title' => 'Eski sonuç listesi', 'url' => 'https://www.aa.com.tr/eski', 'source_name' => 'AA', 'published_at' => '2024-01-10T10:00:00+03:00'];
        $stale = ArchiveSearch::factory()->for($user)->create(['query' => 'faiz', 'from_date' => '2024-01-01', 'to_date' => '2024-01-31', 'results' => [$old]]);
        $stale->forceFill(['updated_at' => now()->subDays(2)])->saveQuietly();
        $fresh = ArchiveSearch::factory()->for($user)->create(['query' => 'faiz', 'from_date' => '2024-02-01', 'to_date' => '2024-02-28', 'results' => [$old]]);

        $this->actingAs($user)->get(route('articles.archive', ['saved' => $stale->id]))
            ->assertOk()
            ->assertSee('Faiz kararı açıklandı')
            ->assertDontSee('Eski sonuç listesi');
        $this->actingAs($user)->get(route('articles.archive', ['saved' => $fresh->id]))
            ->assertOk()
            ->assertSee('Eski sonuç listesi');

        $this->assertSame(2, $user->archiveSearches()->count());
    }

    public function test_result_counts_use_a_thousands_separator(): void
    {
        $user = $this->userOnPlan(true);
        $results = array_map(fn (int $i): array => ['title' => "Haber {$i}.", 'url' => "https://www.aa.com.tr/{$i}", 'source_name' => 'AA',
            'published_at' => CarbonImmutable::parse('2024-01-31 12:00')->subMinutes($i)->toIso8601String()], range(1, 1500));
        $saved = ArchiveSearch::factory()->for($user)->create(['results' => $results]);

        $this->actingAs($user)->get(route('articles.archive', ['saved' => $saved->id]))
            ->assertOk()
            ->assertSee('(1.500 haber)')
            ->assertSee('1.500 haber');
    }

    public function test_saved_results_are_paged_with_a_chosen_page_size(): void
    {
        $user = $this->userOnPlan(true);
        $results = array_map(fn (int $i): array => ['title' => "Haber {$i}.", 'url' => "https://www.aa.com.tr/{$i}", 'source_name' => 'AA',
            'published_at' => CarbonImmutable::parse('2024-01-31 12:00')->subMinutes($i)->toIso8601String()], range(1, 120));
        $saved = ArchiveSearch::factory()->for($user)->create(['results' => $results]);

        $this->actingAs($user)->get(route('articles.archive', ['saved' => $saved->id]))
            ->assertOk()
            ->assertSee('Haber 50.')
            ->assertDontSee('Haber 51.')
            ->assertSee(route('articles.archive', ['saved' => $saved->id, 'per_page' => 50, 'page' => 2]));

        $this->actingAs($user)->get(route('articles.archive', ['saved' => $saved->id, 'per_page' => 100, 'page' => 2]))
            ->assertOk()
            ->assertSee('Haber 101.')
            ->assertSee('Haber 120.')
            ->assertDontSee('Haber 100.');

        $this->actingAs($user)->get(route('articles.archive', ['saved' => $saved->id, 'per_page' => 7]))
            ->assertOk()
            ->assertSee('Haber 50.')
            ->assertDontSee('Haber 51.');
    }

    public function test_cut_notice_counts_the_results_left_after_dates_were_corrected(): void
    {
        $results = array_map(fn (int $i): array => ['title' => "Haber {$i}", 'url' => "https://www.aa.com.tr/{$i}", 'source_name' => 'AA',
            'published_at' => CarbonImmutable::parse('2024-01-31 12:00')->subDays($i)->toIso8601String()], range(1, 3));
        $search = ArchiveSearch::factory()->make(['results' => $results, 'is_truncated' => true]);

        $this->assertSame('En yeni 3 haber gösteriliyor; en eskisi 28.01.2024 12:00. Tamamı için tarih aralığını daraltın.', $search->truncationNotice());
    }

    public function test_archive_search_adds_bing_news_results_from_trusted_sources(): void
    {
        $this->ingest([]);
        Http::fake(['www.bing.com/*' => Http::response($this->bingRss([
            ['Başkan Aşgın konuştu', 'https://www.aa.com.tr/asgin', 'Mon, 15 Jan 2024 10:00:00 GMT', 'Halil İbrahim Aşgın açıklama yaptı'],
            ['Yerel sitede Aşgın', 'https://www.yaylahaber.com.tr/asgin', 'Mon, 15 Jan 2024 10:00:00 GMT', 'Halil İbrahim Aşgın'],
            ['Eski Aşgın haberi', 'https://www.aa.com.tr/eski', 'Mon, 15 Jan 2018 10:00:00 GMT', 'Halil İbrahim Aşgın'],
            ['Halil başka biri', 'https://www.aa.com.tr/halil', 'Mon, 15 Jan 2024 10:00:00 GMT', 'Halil Ergün dizide'],
        ]))]);

        $this->actingAs($this->userOnPlan(true))
            ->get(route('articles.archive', ['q' => 'halil ibrahim aşgın', 'from' => '2024-01-01', 'to' => '2024-01-31']))
            ->assertOk()
            ->assertSee('Başkan Aşgın konuştu')
            ->assertSee('https://www.aa.com.tr/asgin')
            ->assertDontSee('Yerel sitede Aşgın')
            ->assertDontSee('Eski Aşgın haberi')
            ->assertDontSee('Halil başka biri');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'www.bing.com/news/search')
            && $request['q'] === 'halil ibrahim aşgın' && $request['format'] === 'rss');
    }

    public function test_feed_and_bing_titles_are_cleaned_like_page_titles(): void
    {
        $this->ingest([['SON DAKİKA | Ocak faiz kararı - AA', 'https://www.aa.com.tr/ocak', 'Mon, 15 Jan 2024 10:00:00 +0300']]);
        Http::fake(['www.bing.com/*' => Http::response($this->bingRss([
            ['Son dakika haberi: Şubat faiz kararı - AA', 'https://www.aa.com.tr/subat', 'Mon, 22 Jan 2024 10:00:00 GMT', 'faiz'],
        ]))]);

        $this->actingAs($this->userOnPlan(true))
            ->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-01-01', 'to' => '2024-01-31']))
            ->assertOk();

        $this->assertSame(['Şubat faiz kararı', 'Ocak faiz kararı'], array_column(ArchiveSearch::sole()->results, 'title'));
    }

    public function test_bing_is_left_alone_for_a_while_after_rate_limiting(): void
    {
        $this->ingest([]);
        Http::fake(['www.bing.com/*' => Http::response('', 429)]);
        $user = $this->userOnPlan(true);

        $this->actingAs($user)->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-01-01', 'to' => '2024-01-31']))->assertOk();
        $this->actingAs($user)->get(route('articles.archive', ['q' => 'enflasyon', 'from' => '2024-01-01', 'to' => '2024-01-31']))->assertOk();

        // Faking Bing resets the recorder, so this counts Bing requests only: the second search skips it.
        Http::assertSentCount(1);
    }

    public function test_searches_are_saved_once_and_reopen_without_searching_again(): void
    {
        $this->ingest([['Ocak faiz kararı', 'https://www.aa.com.tr/ocak', 'Mon, 15 Jan 2024 10:00:00 +0300']]);
        $user = $this->userOnPlan(true);
        $params = ['q' => 'faiz', 'from' => '2024-01-01', 'to' => '2024-01-31'];

        $this->actingAs($user)->get(route('articles.archive', $params))->assertOk();
        $this->actingAs($user)->get(route('articles.archive', $params))->assertOk();

        $saved = $user->archiveSearches()->sole();
        $this->assertSame('faiz', $saved->query);
        $this->assertCount(1, $saved->results);

        $this->actingAs($user)->get(route('articles.archive'))->assertSee('Kayıtlı aramalar')->assertSee('1 haber');
        $this->actingAs($user)->get(route('articles.archive', ['saved' => $saved->id]))
            ->assertOk()
            ->assertSee('Ocak faiz kararı');
    }

    public function test_users_cannot_open_other_users_saved_searches(): void
    {
        $other = ArchiveSearch::factory()->create();

        $this->actingAs($this->userOnPlan(true))
            ->get(route('articles.archive', ['saved' => $other->id]))
            ->assertNotFound();
    }

    public function test_saved_search_downloads_as_pdf_with_clickable_links(): void
    {
        $user = $this->userOnPlan(true);
        $search = ArchiveSearch::factory()->for($user)->create([
            'query' => 'merkez bankası',
            'results' => [[
                'title' => 'Faiz kararı açıklandı',
                'url' => 'https://www.aa.com.tr/faiz-karari',
                'source_name' => 'AA',
                'published_at' => '2024-01-15T10:00:00+03:00',
            ]],
        ]);

        $response = $this->actingAs($user)->get(route('articles.archive.pdf', $search));

        $response->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('newsbird-merkez-bankasi-20240101-20240131.pdf', $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('/URI (https://www.aa.com.tr/faiz-karari)', $response->getContent());
        // The logo must stay a JPEG: dompdf needs the GD extension for PNGs, and production has no GD.
        $this->assertStringContainsString('/DCTDecode', $response->getContent());
    }

    public function test_pdf_export_is_limited_to_own_searches_on_archive_plans(): void
    {
        $other = ArchiveSearch::factory()->create();
        $this->actingAs($this->userOnPlan(true))->get(route('articles.archive.pdf', $other))->assertNotFound();

        $user = $this->userOnPlan(false);
        $own = ArchiveSearch::factory()->for($user)->create();
        $this->actingAs($user)->get(route('articles.archive.pdf', $own))->assertForbidden();
    }

    public function test_user_deletes_only_own_saved_searches(): void
    {
        $user = $this->userOnPlan(true);
        $own = ArchiveSearch::factory()->for($user)->create();
        $other = ArchiveSearch::factory()->create();

        $this->actingAs($user)->delete(route('articles.archive.destroy', $other))->assertNotFound();
        $this->actingAs($user)->delete(route('articles.archive.destroy', $own))
            ->assertRedirect(route('articles.archive'))
            ->assertSessionHas('status');

        $this->assertModelMissing($own);
        $this->assertModelExists($other);
    }

    public function test_admin_toggles_archive_search_on_a_plan(): void
    {
        $plan = Plan::factory()->create(['min_interval_hours' => 6]);
        $admin = User::factory()->create(['is_admin' => true]);
        $fields = ['name' => $plan->name, 'price' => 0, 'max_trackers' => 3, 'max_members' => 1, 'min_interval_hours' => 6];

        $this->actingAs($admin)->patch(route('admin.plans.update', $plan), [...$fields, 'has_archive_search' => '1'])->assertRedirect();
        $this->assertTrue($plan->fresh()->allowsArchiveSearch());

        $this->actingAs($admin)->patch(route('admin.plans.update', $plan), $fields)->assertRedirect();
        $this->assertFalse($plan->fresh()->allowsArchiveSearch());
    }

    public function test_admin_edits_plan_card_features(): void
    {
        $plan = Plan::factory()->create(['min_interval_hours' => 6]);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->patch(route('admin.plans.update', $plan), [
            'name' => $plan->name, 'price' => 0, 'max_trackers' => 3, 'max_members' => 1, 'min_interval_hours' => 6,
            'features' => "  Öncelikli destek \r\n\r\nHaftalık rapor\n",
        ])->assertRedirect();

        $this->assertSame(['Öncelikli destek', 'Haftalık rapor'], $plan->fresh()->features);
        $this->get(route('plans.index'))->assertSee('Öncelikli destek')->assertSee('Haftalık rapor');
    }

    public function test_invalid_date_ranges_are_rejected(): void
    {
        Http::fake();

        $this->actingAs($this->userOnPlan(true))
            ->get(route('articles.archive', ['q' => 'faiz', 'from' => '2024-02-01', 'to' => '2024-01-01']))
            ->assertSessionHasErrors('from');

        Http::assertNothingSent();
    }

    /**
     * Ingest one AA feed holding the given items.
     *
     * @param  list<array{0: string, 1: string, 2: string}>  $items
     */
    private function ingest(array $items): void
    {
        Source::factory()->create(['name' => 'AA', 'domain' => 'aa.com.tr', 'feed_url' => 'https://www.aa.com.tr/rss']);
        $xml = '<?xml version="1.0"?><rss><channel>';

        foreach ($items as [$title, $url, $date]) {
            $xml .= "<item><title>{$title}</title><link>{$url}</link><pubDate>{$date}</pubDate></item>";
        }

        Http::fake(['www.aa.com.tr/*' => Http::response($xml.'</channel></rss>')]);
        app(NewsSearch::class)->ingestFeeds();
    }

    /**
     * A Bing News RSS answer; links go through Bing's click tracker like the real feed.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $items
     */
    private function bingRss(array $items): string
    {
        $xml = '<?xml version="1.0" encoding="utf-8" ?><rss version="2.0" xmlns:News="https://www.bing.com/news"><channel><title>t</title>';

        foreach ($items as [$title, $url, $date, $description]) {
            $link = 'http://www.bing.com/news/apiclick.aspx?ref=FexRss&amp;aid=&amp;url='.rawurlencode($url).'&amp;mkt=tr-tr';
            $xml .= "<item><title>{$title}</title><link>{$link}</link><description>{$description}</description><pubDate>{$date}</pubDate><News:Source>Kaynak</News:Source></item>";
        }

        return $xml.'</channel></rss>';
    }
}
