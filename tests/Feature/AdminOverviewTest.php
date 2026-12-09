<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Source;
use App\Models\Subscription;
use App\Models\Tracker;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_users_cannot_open_the_overview(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.overview.index'))->assertForbidden();
    }

    public function test_overview_shows_revenue_subscriptions_and_health(): void
    {
        $this->seed(PlanSeeder::class);
        $pro = Plan::where('slug', 'pro')->sole();
        $business = Plan::where('slug', 'business')->sole();
        $admin = User::factory()->admin()->create(['created_at' => now()->subMonths(3)]);

        Subscription::factory()->count(2)->create(['plan_id' => $pro->id]);
        $businessSubscription = Subscription::factory()->create(['plan_id' => $business->id]);
        Subscription::factory()->create(['plan_id' => $pro->id, 'status' => SubscriptionStatus::Canceled, 'canceled_at' => now()->subDays(3)]);
        Subscription::factory()->create(['plan_id' => $pro->id, 'status' => SubscriptionStatus::Unpaid]);

        $payer = $businessSubscription->user;
        Payment::factory()->for($payer)->for($businessSubscription)->create(['amount' => 49900]);
        Payment::factory()->for($payer)->for($businessSubscription)->create(['amount' => 14900]);
        Payment::factory()->for($payer)->for($businessSubscription)->create(['amount' => 99900, 'created_at' => now()->subDays(40)]);
        Payment::factory()->for($payer)->for($businessSubscription)->create(['amount' => 14900, 'status' => PaymentStatus::Failed]);

        Tracker::factory()->for($payer)->count(3)->create(['is_active' => true]);
        Tracker::factory()->for($payer)->create(['is_active' => false]);
        Source::factory()->create(['feed_url' => 'https://a.example/rss', 'feed_failures' => 2]);
        Source::factory()->create(['feed_url' => 'https://b.example/rss']);

        $this->actingAs($admin)->get(route('admin.overview.index'))
            ->assertOk()
            ->assertViewHas('stats', fn (array $stats) => $stats === [
                'mrr' => 2 * 14900 + 49900,
                'activeSubscriptions' => 3,
                'canceledSubscriptions' => 1,
                'unpaidSubscriptions' => 1,
                'revenueLast30Days' => 49900 + 14900,
                'failedPaymentsLast30Days' => 1,
                'cancellationsLast30Days' => 1,
                'users' => 6,
                'newUsersLast30Days' => 5,
                'activeTrackers' => 3,
                'failingFeeds' => 1,
            ])
            ->assertSee('797 ₺')
            ->assertSee('648 ₺');
    }

    public function test_overview_lists_users_per_plan(): void
    {
        $this->seed(PlanSeeder::class);
        $admin = User::factory()->admin()->create(['plan_id' => Plan::default()->id]);
        User::factory()->count(2)->create(['plan_id' => Plan::where('slug', 'pro')->sole()->id]);

        $this->actingAs($admin)->get(route('admin.overview.index'))
            ->assertViewHas('planCounts', fn ($planCounts) => $planCounts->pluck('users_count', 'slug')->only(['free', 'pro'])->all() === ['free' => 1, 'pro' => 2]);
    }
}
