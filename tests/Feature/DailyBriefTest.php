<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Tracker;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DailyBriefTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.gemini.key' => 'test-key', 'services.gemini.model' => 'gemini-test']);
    }

    public function test_generates_brief_only_for_trackers_with_fresh_articles(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => "- Faiz sabit kaldı.\n"]]]]],
        ])]);

        $busy = Tracker::factory()->create(['query' => 'faiz']);
        Article::factory()->for($busy)->create(['title' => 'Merkez Bankası faizi sabit tuttu', 'source_name' => 'AA']);
        $quiet = Tracker::factory()->create();
        Article::factory()->for($quiet)->create(['created_at' => now()->subDays(2)]);
        $paused = Tracker::factory()->create(['is_active' => false]);
        Article::factory()->for($paused)->create();

        $this->artisan('trackers:generate-briefs')->assertSuccessful();

        $this->assertSame('- Faiz sabit kaldı.', $busy->fresh()->daily_brief);
        $this->assertNotNull($busy->fresh()->daily_brief_at);
        $this->assertNull($quiet->fresh()->daily_brief);
        $this->assertNull($paused->fresh()->daily_brief);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-goog-api-key', 'test-key')
            && str_contains($request->url(), 'models/gemini-test:generateContent')
            && str_contains($request['contents'][0]['parts'][0]['text'], '[AA] Merkez Bankası faizi sabit tuttu'));
    }

    public function test_api_error_keeps_the_previous_brief(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'quota']], 429)]);

        $tracker = Tracker::factory()->create(['daily_brief' => '- Eski özet', 'daily_brief_at' => now()->subDay()]);
        Article::factory()->for($tracker)->create();

        $this->artisan('trackers:generate-briefs')->assertSuccessful();

        $this->assertSame('- Eski özet', $tracker->fresh()->daily_brief);
    }

    public function test_skips_everything_without_an_api_key(): void
    {
        config(['services.gemini.key' => null]);
        Http::fake();
        Article::factory()->create();

        $this->artisan('trackers:generate-briefs')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_admin_switch_stops_generation_and_hides_briefs(): void
    {
        Http::fake();
        $admin = User::factory()->admin()->create();
        $tracker = Tracker::factory()->create(['daily_brief' => '- Eski özet', 'daily_brief_at' => now()]);
        Article::factory()->for($tracker)->create();

        $this->actingAs($admin)->get(route('admin.settings.index'))->assertOk()->assertSee('Devre dışı bırak');
        $this->actingAs($admin)->patch(route('admin.settings.brief'))->assertRedirect();

        $this->artisan('trackers:generate-briefs')->assertSuccessful();
        Http::assertNothingSent();
        $this->actingAs($tracker->user)->get(route('trackers.show', $tracker))->assertDontSee('- Eski özet');

        $this->actingAs($admin)->patch(route('admin.settings.brief'));
        $this->actingAs($tracker->user)->get(route('trackers.show', $tracker))->assertSee('- Eski özet');
    }

    public function test_regular_users_cannot_switch_briefs(): void
    {
        $this->actingAs(User::factory()->create())->patch(route('admin.settings.brief'))->assertForbidden();
    }

    public function test_tracker_page_shows_the_brief(): void
    {
        $tracker = Tracker::factory()->create(['daily_brief' => '- Faiz sabit kaldı.', 'daily_brief_at' => now()]);

        $this->actingAs($tracker->user)->get(route('trackers.show', $tracker))
            ->assertOk()
            ->assertSee('Günlük özet')
            ->assertSee('- Faiz sabit kaldı.');
    }
}
