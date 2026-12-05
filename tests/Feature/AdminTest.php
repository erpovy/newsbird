<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_admin_changes_a_users_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        $pro = Plan::factory()->create();

        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee($customer->email);
        $this->actingAs($admin)->patch(route('admin.users.update', $customer), ['plan_id' => $pro->id])->assertRedirect();

        $this->assertTrue($customer->fresh()->plan->is($pro));
    }
}
