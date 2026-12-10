<?php

namespace Tests\Feature;

use App\Jobs\RunTracker;
use App\Models\Plan;
use App\Models\Tracker;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

class TrackerManagementTest extends TestCase
{
    use RefreshDatabase;

    private function userOnPlan(int $maxTrackers = 2, int $minInterval = 6): User
    {
        $plan = Plan::factory()->create(['max_trackers' => $maxTrackers, 'min_interval_hours' => $minInterval]);

        return User::factory()->create(['plan_id' => $plan->id]);
    }

    public function test_guests_and_unverified_users_cannot_reach_the_dashboard(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_user_can_create_a_tracker_within_plan_limits(): void
    {
        Bus::fake();
        $user = $this->userOnPlan();

        $this->actingAs($user)
            ->post(route('trackers.store'), ['query' => 'merkez bankası', 'interval_hours' => 6, 'email_notifications' => '1'])
            ->assertRedirect(route('dashboard'));

        $tracker = $user->trackers()->sole();
        Bus::assertDispatchedAfterResponse(RunTracker::class, fn (RunTracker $job): bool => $job->tracker->is($tracker));
        $this->assertTrue($tracker->next_run_at->isFuture());
        $this->assertSame('merkez bankası', $tracker->query);
        $this->assertSame(6, $tracker->interval_hours->value);
        $this->assertTrue($tracker->recipients()->whereKey($user->id)->exists());
    }

    public function test_interval_faster_than_plan_allows_is_rejected(): void
    {
        $this->actingAs($this->userOnPlan(minInterval: 6))
            ->post(route('trackers.store'), ['query' => 'faiz', 'interval_hours' => 1])
            ->assertSessionHasErrors('interval_hours');
    }

    public function test_tracker_limit_is_enforced(): void
    {
        $user = $this->userOnPlan(maxTrackers: 1);
        Tracker::factory()->for($user)->create();

        $this->actingAs($user)
            ->post(route('trackers.store'), ['query' => 'faiz', 'interval_hours' => 6])
            ->assertForbidden();

        $this->assertSame(1, $user->trackers()->count());
    }

    public function test_user_can_pause_and_delete_own_tracker(): void
    {
        $user = $this->userOnPlan();
        $tracker = Tracker::factory()->for($user)->create();

        $this->actingAs($user)->patch(route('trackers.update', $tracker), ['is_active' => 0])->assertRedirect();
        $this->assertFalse($tracker->fresh()->is_active);

        $tracker->update(['next_run_at' => now()->addHours(6)]);
        $this->actingAs($user)->patch(route('trackers.update', $tracker), ['is_active' => 1])->assertRedirect();
        $this->assertNull($tracker->fresh()->next_run_at);

        $this->actingAs($user)->get(route('dashboard'))
            ->assertSee(route('trackers.destroy', $tracker))
            ->assertSee('geri alınamaz');

        $this->actingAs($user)->delete(route('trackers.destroy', $tracker))->assertRedirect(route('dashboard'));
        $this->assertModelMissing($tracker);
    }

    public function test_users_cannot_touch_other_users_trackers(): void
    {
        $tracker = Tracker::factory()->create();
        $intruder = $this->userOnPlan();

        $this->actingAs($intruder)->get(route('trackers.show', $tracker))->assertForbidden();
        $this->actingAs($intruder)->patch(route('trackers.update', $tracker), ['is_active' => 0])->assertForbidden();
        $this->actingAs($intruder)->delete(route('trackers.destroy', $tracker))->assertForbidden();
        $this->assertModelExists($tracker);
    }

    public function test_history_only_shows_own_articles(): void
    {
        $user = $this->userOnPlan();
        $mine = Tracker::factory()->for($user)->hasArticles(1, ['title' => 'Benim haberim'])->create();
        Tracker::factory()->hasArticles(1, ['title' => 'Başkasının haberi'])->create();

        $this->actingAs($user)->get(route('articles.index'))
            ->assertOk()
            ->assertSee('Benim haberim')
            ->assertDontSee('Başkasının haberi');

        $this->actingAs($user)->get(route('trackers.show', $mine))->assertOk()->assertSee('Benim haberim');
    }

    public function test_tracker_page_points_to_dated_search_or_to_the_premium_plans(): void
    {
        $user = $this->userOnPlan();
        $tracker = Tracker::factory()->for($user)->create(['query' => 'merkez bankası']);

        $this->actingAs($user)->get(route('trackers.show', $tracker))
            ->assertOk()
            ->assertSee('Belirli bir tarih aralığında haber arıyorsanız')
            ->assertSee(route('plans.index'));

        $user->plan->update(['has_archive_search' => true]);

        $archive = route('articles.archive', ['prefill' => 'merkez bankası']);
        $this->actingAs($user->fresh())->get(route('trackers.show', $tracker))
            ->assertOk()
            ->assertSee($archive);
        $this->actingAs($user->fresh())->get($archive)
            ->assertOk()
            ->assertSee('value="merkez bankası"', false);
    }

    public function test_app_pages_render(): void
    {
        $this->seed(PlanSeeder::class);
        $user = User::factory()->create();

        foreach (['dashboard', 'articles.index', 'plans.index', 'settings'] as $route) {
            $this->actingAs($user)->get(route($route))->assertOk();
        }

        $this->post(route('logout'));

        foreach (['home', 'login', 'register', 'password.request'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_new_users_get_the_default_plan(): void
    {
        $this->seed(PlanSeeder::class);

        $this->post(route('register'), [
            'name' => 'Ayşe Yılmaz',
            'email' => 'ayse@example.com',
            'password' => 'gizli-sifre-123',
            'password_confirmation' => 'gizli-sifre-123',
            'terms' => '1',
        ])->assertRedirect();

        $this->assertSame('free', User::where('email', 'ayse@example.com')->sole()->plan->slug);
    }
}
