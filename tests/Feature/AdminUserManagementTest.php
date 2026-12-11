<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ArchiveSearch;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Tracker;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_a_read_only_page_of_a_users_account(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create(['name' => 'Ayşe Kaya']);
        Tracker::factory()->for($customer)->hasArticles(2)->create(['query' => 'merkez bankası']);
        ArchiveSearch::factory()->for($customer)->create(['query' => 'deprem haberleri']);
        Payment::factory()->for($customer)->create(['plan_name' => 'Pro Plan']);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee(route('admin.users.show', $customer));

        $this->actingAs($admin)->get(route('admin.users.show', $customer))
            ->assertOk()
            ->assertSee('Ayşe Kaya')
            ->assertSee($customer->email)
            ->assertSee('merkez bankası')
            ->assertSee('deprem haberleri')
            ->assertSee('Pro Plan')
            ->assertDontSee('Son işlemler');
    }

    public function test_regular_users_cannot_see_or_edit_other_accounts(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->get(route('admin.users.show', $other))->assertForbidden();
        $this->actingAs($user)->patch(route('admin.users.update', $other), ['name' => 'X'])->assertForbidden();
        $this->actingAs($user)->post(route('admin.users.password-reset', $other))->assertForbidden();
    }

    public function test_admin_edits_name_email_verification_and_plan(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->unverified()->create();
        $pro = Plan::factory()->create();

        $this->actingAs($admin)->patch(route('admin.users.update', $customer), [
            'name' => 'Yeni Ad', 'email' => 'yeni@ornek.com', 'email_verified' => '1', 'plan_id' => $pro->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $customer->refresh();
        $this->assertSame('Yeni Ad', $customer->name);
        $this->assertSame('yeni@ornek.com', $customer->email);
        $this->assertNotNull($customer->email_verified_at);
        $this->assertTrue($customer->plan->is($pro));

        $this->actingAs($admin)->patch(route('admin.users.update', $customer), [
            'name' => 'Yeni Ad', 'email' => $admin->email, 'email_verified' => '0', 'plan_id' => $pro->id,
        ])->assertSessionHasErrors('email');

        $this->actingAs($admin)->patch(route('admin.users.update', $customer), [
            'name' => 'Yeni Ad', 'email' => 'yeni@ornek.com', 'email_verified' => '0', 'plan_id' => $pro->id,
        ])->assertSessionHasNoErrors();
        $this->assertNull($customer->fresh()->email_verified_at);
    }

    public function test_admin_sends_a_password_reset_link_without_seeing_the_password(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.users.password-reset', $customer))
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($customer, ResetPassword::class);
    }

    public function test_only_super_admins_grant_super_admin_and_admins_cannot_touch_super_admins(): void
    {
        $super = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();

        $this->actingAs($admin)->patch(route('admin.users.super-admin', $customer))->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.users.update', $super), ['name' => 'X'])->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.users.admin', $super))->assertForbidden();
        $this->actingAs($admin)->patch(route('admin.users.suspension', $super))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.users.destroy', $super))->assertForbidden();
        $this->assertTrue($super->fresh()->is_super_admin);

        $this->actingAs($super)->patch(route('admin.users.super-admin', $customer))->assertRedirect();
        $this->assertTrue($customer->fresh()->is_super_admin);
        $this->assertTrue($customer->fresh()->is_admin);

        $this->actingAs($super)->patch(route('admin.users.admin', $customer))->assertRedirect();
        $this->assertFalse($customer->fresh()->is_admin);
        $this->assertFalse($customer->fresh()->is_super_admin);

        $this->actingAs($super)->patch(route('admin.users.super-admin', $super))->assertForbidden();
    }

    public function test_make_admin_command_can_create_the_first_super_admin(): void
    {
        $user = User::factory()->create();

        $this->artisan('app:make-admin', ['email' => $user->email, '--super' => true])->assertSuccessful();

        $this->assertTrue($user->fresh()->is_admin);
        $this->assertTrue($user->fresh()->is_super_admin);
    }

    public function test_user_actions_are_recorded_without_secrets(): void
    {
        $user = User::factory()->create(['password' => 'gizli-sifre-123']);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'gizli-sifre-123']);
        $this->actingAs($user)->post(route('trackers.store'), ['query' => 'faiz kararı', 'interval_hours' => 6]);
        $this->actingAs($user)->get(route('dashboard'));
        $this->actingAs($user)->get(route('articles.archive'));
        $this->actingAs($user)->put(route('user-password.update'), [
            'current_password' => 'gizli-sifre-123', 'password' => 'yeni-sifre-456', 'password_confirmation' => 'yeni-sifre-456',
        ]);
        $this->actingAs($user)->post(route('billing.start', Plan::factory()->create(['slug' => 'pro'])), [
            'name' => 'Ayşe', 'surname' => 'Kaya', 'identity_number' => '12345678901', 'gsm_number' => '+905551112233', 'city' => 'Ankara', 'address' => 'Çankaya Sokak 5',
        ]);
        $this->actingAs($user)->post(route('logout'));

        $logs = ActivityLog::orderBy('id')->get();
        $this->assertSame(['login.store', 'trackers.store', 'user-password.update', 'billing.start', 'logout'], $logs->pluck('action')->all());
        $this->assertSame('faiz kararı', $logs[1]->details['input']['query']);
        $this->assertSame($user->email, $logs[0]->user_email);
        $this->assertStringNotContainsString('sifre', $logs->toJson());
        $this->assertStringNotContainsString('12345678901', $logs->toJson());
        $this->assertStringNotContainsString('5551112233', $logs->toJson());
        $this->assertStringNotContainsString('Sokak', $logs->toJson());
        $this->assertSame(0, ActivityLog::where('action', 'login.store')->where('user_id', '!=', $user->id)->count());
    }

    public function test_activity_survives_account_deletion_and_failed_logins_are_not_tied_to_anyone(): void
    {
        $user = User::factory()->create(['password' => 'gizli-sifre-123']);

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'yanlis']);
        $this->assertSame(0, ActivityLog::count());

        $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'gizli-sifre-123']);

        $this->assertSame($user->email, ActivityLog::where('action', 'account.destroy')->sole()->user_email);
    }

    public function test_only_super_admins_open_the_activity_panel(): void
    {
        $super = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();
        ActivityLog::create(['user_id' => $customer->id, 'user_email' => $customer->email, 'action' => 'trackers.store',
            'method' => 'POST', 'path' => 'trackers', 'status' => 302, 'details' => ['input' => ['query' => 'seçim sonuçları']]]);

        $this->actingAs($admin)->get(route('admin.activity.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.overview.index'))->assertDontSee(route('admin.activity.index'));
        $this->actingAs($admin)->get(route('admin.users.show', $customer))->assertDontSee('seçim sonuçları');

        $this->actingAs($super)->get(route('admin.overview.index'))->assertSee(route('admin.activity.index'));
        $this->actingAs($super)->get(route('admin.activity.index', ['q' => $customer->email]))
            ->assertOk()
            ->assertSee('Görev oluşturdu')
            ->assertSee('seçim sonuçları');
        $this->actingAs($super)->get(route('admin.users.show', $customer))
            ->assertSee('Son işlemler')
            ->assertSee('seçim sonuçları');
    }

    public function test_daily_prune_deletes_activity_older_than_the_retention_window(): void
    {
        $user = User::factory()->create();
        $row = fn (string $action) => ActivityLog::create(['user_id' => $user->id, 'user_email' => $user->email,
            'action' => $action, 'method' => 'POST', 'path' => 'x', 'status' => 302]);

        $this->travel(-(ActivityLog::RETENTION_DAYS + 1))->days();
        $row('old');
        $this->travelBack();
        $this->travel(-(ActivityLog::RETENTION_DAYS - 1))->days();
        $row('recent');
        $this->travelBack();

        $this->artisan('model:prune', ['--model' => [ActivityLog::class]])->assertSuccessful();

        $this->assertSame(['recent'], ActivityLog::pluck('action')->all());
    }
}
