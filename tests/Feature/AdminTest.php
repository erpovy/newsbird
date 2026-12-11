<?php

namespace Tests\Feature;

use App\Enums\TrackerInterval;
use App\Models\Plan;
use App\Models\Source;
use App\Models\Subscription;
use App\Models\Tracker;
use App\Models\User;
use App\Services\Iyzico\IyzicoException;
use App\Services\Iyzico\IyzicoGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_regular_users_cannot_open_admin_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.sources.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.sources.store'), ['name' => 'X', 'domain' => 'x.com'])->assertForbidden();
    }

    public function test_admin_link_is_shown_only_to_admins(): void
    {
        $adminUrl = route('admin.overview.index');

        $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertDontSee($adminUrl);
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertSee($adminUrl);
    }

    public function test_admin_sees_every_registered_user(): void
    {
        $admin = User::factory()->admin()->create();
        $newcomer = User::factory()->unverified()->create();

        $this->actingAs($admin)->get(route('admin.users.index'))
            ->assertOk()
            ->assertSee($newcomer->email)
            ->assertSee('(2)');
    }

    public function test_admin_manages_sources(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.sources.index'))->assertOk();
        $this->actingAs($admin)
            ->post(route('admin.sources.store'), ['name' => 'Örnek', 'domain' => 'Ornek.COM', 'feed_url' => 'https://ornek.com/rss'])
            ->assertRedirect();

        $source = Source::sole();
        $this->assertSame('ornek.com', $source->domain);

        $this->actingAs($admin)->patch(route('admin.sources.update', $source))->assertRedirect();
        $this->assertFalse($source->fresh()->is_active);

        $this->actingAs($admin)->post(route('admin.sources.store'), ['name' => 'Bad', 'domain' => 'not a domain'])
            ->assertSessionHasErrors('domain');
    }

    public function test_admin_searches_and_filters_sources(): void
    {
        $admin = User::factory()->admin()->create();
        Source::factory()->create(['name' => 'Bozuk Haber', 'domain' => 'bozuk.com', 'feed_url' => 'https://bozuk.com/rss', 'feed_failures' => 3]);
        Source::factory()->create(['name' => 'Kapalı Haber', 'domain' => 'kapali.com', 'is_active' => false]);
        Source::factory()->create(['name' => 'Sağlam Haber', 'domain' => 'saglam.com']);

        $this->actingAs($admin)->get(route('admin.sources.index', ['filter' => 'failing']))
            ->assertOk()->assertSee('bozuk.com')->assertDontSee('kapali.com')->assertDontSee('saglam.com');
        $this->actingAs($admin)->get(route('admin.sources.index', ['filter' => 'inactive']))
            ->assertSee('kapali.com')->assertDontSee('bozuk.com');
        $this->actingAs($admin)->get(route('admin.sources.index', ['q' => 'SAĞLAM']))
            ->assertSee('saglam.com')->assertDontSee('bozuk.com');
        $this->actingAs($admin)->get(route('admin.sources.index', ['q' => 'yok-boyle']))
            ->assertSee('Bu aramaya uyan kaynak yok.');
    }

    public function test_admin_changes_a_users_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $pro = Plan::factory()->create();

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee($customer->email);
        $this->actingAs($admin)->patch(route('admin.users.update', $customer), ['plan_id' => $pro->id])->assertRedirect();

        $this->assertTrue($customer->fresh()->plan->is($pro));
    }

    public function test_admin_changes_a_plan_price_and_gets_a_new_iyzico_pricing_plan(): void
    {
        config(['services.iyzico.api_key' => 'key', 'services.iyzico.product_reference' => 'product-ref']);
        $admin = User::factory()->admin()->create();
        $pro = Plan::factory()->create(['price_monthly' => 14900, 'iyzico_pricing_plan_reference' => 'old-ref']);

        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('createPricingPlan')
            ->withArgs(fn (string $product, Plan $plan) => $product === 'product-ref' && $plan->price_monthly === 19950)
            ->once()
            ->andReturn('new-ref'));

        $this->actingAs($admin)->get(route('admin.plans.index'))->assertOk()->assertSee($pro->name);
        $this->actingAs($admin)->patch(route('admin.plans.update', $pro), [
            'name' => 'Pro+', 'price' => '199.50', 'max_trackers' => 20, 'max_members' => 1, 'min_interval_hours' => 3,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $pro->refresh();
        $this->assertSame('Pro+', $pro->name);
        $this->assertSame(19950, $pro->price_monthly);
        $this->assertSame('new-ref', $pro->iyzico_pricing_plan_reference);
    }

    public function test_plan_is_not_saved_when_iyzico_rejects_the_new_price(): void
    {
        config(['services.iyzico.api_key' => 'key', 'services.iyzico.product_reference' => 'product-ref']);
        $admin = User::factory()->admin()->create();
        $pro = Plan::factory()->create(['price_monthly' => 14900, 'iyzico_pricing_plan_reference' => 'old-ref']);

        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('createPricingPlan')->andThrow(new IyzicoException('hata')));

        $this->actingAs($admin)->patch(route('admin.plans.update', $pro), [
            'name' => $pro->name, 'price' => '199', 'max_trackers' => 3, 'max_members' => 1, 'min_interval_hours' => 6,
        ])->assertSessionHasErrors('price');

        $this->assertSame(14900, $pro->fresh()->price_monthly);
        $this->assertSame('old-ref', $pro->fresh()->iyzico_pricing_plan_reference);
    }

    public function test_lowering_plan_limits_pauses_extra_trackers_and_default_plan_stays_free(): void
    {
        $admin = User::factory()->admin()->create();
        $free = Plan::factory()->create(['is_default' => true, 'max_trackers' => 3, 'max_members' => 1, 'min_interval_hours' => 6]);
        $customer = User::factory()->create(['plan_id' => null]);
        Tracker::factory()->count(3)->for($customer)->create(['interval_hours' => TrackerInterval::SixHours, 'is_active' => true]);

        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldNotReceive('createPricingPlan'));

        $this->actingAs($admin)->patch(route('admin.plans.update', $free), [
            'name' => $free->name, 'price' => '49', 'max_trackers' => 1, 'max_members' => 1, 'min_interval_hours' => 12,
        ])->assertSessionHasErrors('price');

        $this->actingAs($admin)->patch(route('admin.plans.update', $free), [
            'name' => $free->name, 'price' => '0', 'max_trackers' => 1, 'max_members' => 1, 'min_interval_hours' => 12,
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $customer->trackers()->where('is_active', true)->count());
        $this->assertSame(0, $customer->trackers()->where('interval_hours', '<', 12)->count());
    }

    public function test_admin_toggles_admin_rights_and_suspends_users_but_not_themselves(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();

        $this->actingAs($admin)->patch(route('admin.users.admin', $customer))->assertRedirect();
        $this->assertTrue($customer->fresh()->is_admin);

        $this->actingAs($admin)->patch(route('admin.users.suspension', $customer))->assertRedirect();
        $this->assertNotNull($customer->fresh()->suspended_at);

        $this->actingAs($admin)->patch(route('admin.users.admin', $admin))->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.users.suspension', $admin))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.users.destroy', $admin))->assertForbidden();
    }

    public function test_suspended_user_is_logged_out_and_their_trackers_do_not_run(): void
    {
        $user = User::factory()->create(['suspended_at' => now()]);
        Tracker::factory()->for($user)->create(['next_run_at' => null]);

        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->artisan('trackers:dispatch-due')->expectsOutputToContain('0 görev');
    }

    public function test_deleting_a_user_cancels_their_subscription_first(): void
    {
        $admin = User::factory()->admin()->create();
        $subscription = Subscription::factory()->create();
        $customer = $subscription->user;

        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('cancel')
            ->with($subscription->iyzico_subscription_reference)->once());

        $this->actingAs($admin)->delete(route('admin.users.destroy', $customer))->assertRedirect();

        $this->assertModelMissing($customer);
        $this->assertModelMissing($subscription);
    }

    public function test_user_is_kept_when_their_subscription_cannot_be_cancelled(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = Subscription::factory()->create()->user;

        $this->mock(IyzicoGateway::class, fn (MockInterface $mock) => $mock->shouldReceive('cancel')->andThrow(new IyzicoException('hata')));

        $this->actingAs($admin)->delete(route('admin.users.destroy', $customer))->assertSessionHasErrors('payment');

        $this->assertModelExists($customer);
    }
}
