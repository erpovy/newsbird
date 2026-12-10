<?php

namespace Tests\Feature;

use App\Enums\TeamRole;
use App\Jobs\RunTracker;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\Tracker;
use App\Models\User;
use App\Notifications\NewArticlesFound;
use App\Notifications\TeamInvitationSent;
use App\Services\NewsSearch;
use Carbon\CarbonImmutable;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    private Plan $pro;

    private Plan $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->pro = Plan::where('slug', 'pro')->sole();
        $this->business = Plan::where('slug', 'business')->sole();
    }

    public function test_owner_on_a_team_plan_invites_by_email_and_the_team_is_created(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['plan_id' => $this->business->id]);

        $this->actingAs($owner)
            ->post(route('team.invitations.store'), ['email' => 'Ayse@Example.com', 'role' => 'admin'])
            ->assertRedirect(route('team.index'));

        $invitation = TeamInvitation::sole();
        $this->assertSame('ayse@example.com', $invitation->email);
        $this->assertSame(TeamRole::Admin, $invitation->role);
        $this->assertTrue($owner->fresh()->ownedTeam->is($invitation->team));
        $this->assertSame(TeamRole::Owner, $owner->fresh()->team_role);
        Notification::assertSentOnDemand(TeamInvitationSent::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'ayse@example.com');
    }

    public function test_plans_without_seats_cannot_invite(): void
    {
        $owner = User::factory()->create(['plan_id' => $this->pro->id]);

        $this->actingAs($owner)->post(route('team.invitations.store'), ['email' => 'a@example.com', 'role' => 'member'])->assertForbidden();
        $this->assertDatabaseCount('team_invitations', 0);
    }

    public function test_invitations_stop_at_the_seat_limit(): void
    {
        Notification::fake();
        $team = $this->teamOnPlan($this->business);
        TeamInvitation::factory()->for($team)->count(4)->create();

        $this->actingAs($team->owner)
            ->post(route('team.invitations.store'), ['email' => 'sixth@example.com', 'role' => 'member'])
            ->assertSessionHasErrors('email');
    }

    public function test_accepting_moves_the_members_trackers_to_the_team_and_shares_plan(): void
    {
        $team = $this->teamOnPlan($this->business);
        $ownerTracker = Tracker::factory()->for($team->owner)->create();
        $member = User::factory()->create(['email' => 'uye@example.com']);
        $memberTracker = Tracker::factory()->for($member)->create();
        $invitation = TeamInvitation::factory()->for($team)->create(['email' => 'uye@example.com']);

        $this->actingAs($member)->post(route('team.invitations.accept', $invitation->token))->assertRedirect(route('dashboard'));

        $member->refresh();
        $this->assertTrue($member->team->is($team));
        $this->assertSame(TeamRole::Member, $member->team_role);
        $this->assertTrue($memberTracker->fresh()->user->is($team->owner));
        $this->assertModelMissing($invitation);
        $this->assertTrue($member->currentPlan()->is($this->business));

        $this->actingAs($member)->get(route('dashboard'))->assertSee($ownerTracker->query)->assertSee($memberTracker->query);
        $this->actingAs($member)->get(route('trackers.show', $ownerTracker))->assertOk();
    }

    public function test_invitation_only_works_for_its_own_email_and_before_it_expires(): void
    {
        $team = $this->teamOnPlan($this->business);
        $invitation = TeamInvitation::factory()->for($team)->create(['email' => 'uye@example.com']);
        $expired = TeamInvitation::factory()->for($team)->create(['email' => 'eski@example.com', 'expires_at' => now()->subMinute()]);

        $this->actingAs(User::factory()->create())->post(route('team.invitations.accept', $invitation->token))->assertSessionHasErrors('invitation');
        $this->actingAs(User::factory()->create(['email' => 'eski@example.com']))->post(route('team.invitations.accept', $expired->token))->assertSessionHasErrors('invitation');

        $this->assertDatabaseMissing('users', ['team_id' => $team->id, 'team_role' => 'member']);
    }

    public function test_users_with_a_paid_subscription_must_cancel_before_joining(): void
    {
        $team = $this->teamOnPlan($this->business);
        $member = Subscription::factory()->create()->user;
        $invitation = TeamInvitation::factory()->for($team)->create(['email' => $member->email]);

        $this->actingAs($member)->post(route('team.invitations.accept', $invitation->token))->assertSessionHasErrors('invitation');

        $this->assertNull($member->fresh()->team_id);
    }

    public function test_admins_invite_and_remove_members_but_not_admins_or_the_owner(): void
    {
        Notification::fake();
        $team = $this->teamOnPlan($this->business);
        $admin = $this->join($team, TeamRole::Admin);
        $otherAdmin = $this->join($team, TeamRole::Admin);
        $member = $this->join($team, TeamRole::Member);

        $this->actingAs($admin)->post(route('team.invitations.store'), ['email' => 'x@example.com', 'role' => 'admin'])->assertSessionHasErrors('role');
        $this->actingAs($admin)->post(route('team.invitations.store'), ['email' => 'x@example.com', 'role' => 'member'])->assertRedirect();

        $this->actingAs($admin)->delete(route('team.members.destroy', $team->owner))->assertForbidden();
        $this->actingAs($admin)->delete(route('team.members.destroy', $otherAdmin))->assertForbidden();
        $this->actingAs($admin)->delete(route('team.members.destroy', $member))->assertRedirect();

        $this->assertNull($member->fresh()->team_id);
    }

    public function test_members_cannot_manage_the_team(): void
    {
        $team = $this->teamOnPlan($this->business);
        $member = $this->join($team, TeamRole::Member);
        $other = $this->join($team, TeamRole::Member);

        $this->actingAs($member)->post(route('team.invitations.store'), ['email' => 'x@example.com', 'role' => 'member'])->assertForbidden();
        $this->actingAs($member)->delete(route('team.members.destroy', $other))->assertForbidden();
        $this->actingAs($member)->patch(route('team.members.update', $other), ['role' => 'admin'])->assertForbidden();
    }

    public function test_only_the_owner_changes_roles(): void
    {
        $team = $this->teamOnPlan($this->business);
        $admin = $this->join($team, TeamRole::Admin);
        $member = $this->join($team, TeamRole::Member);

        $this->actingAs($admin)->patch(route('team.members.update', $member), ['role' => 'admin'])->assertForbidden();
        $this->actingAs($team->owner)->patch(route('team.members.update', $member), ['role' => 'admin'])->assertRedirect();
        $this->actingAs($team->owner)->patch(route('team.members.update', $team->owner), ['role' => 'member'])->assertForbidden();

        $this->assertSame(TeamRole::Admin, $member->fresh()->team_role);
    }

    public function test_member_leaves_and_shared_trackers_stay_with_the_team(): void
    {
        $team = $this->teamOnPlan($this->business);
        $tracker = Tracker::factory()->for($team->owner)->create();
        $member = $this->join($team, TeamRole::Member);
        $tracker->recipients()->attach($member->id);

        $this->actingAs($member)->post(route('team.leave'))->assertRedirect(route('dashboard'));

        $member->refresh();
        $this->assertNull($member->team_id);
        $this->assertFalse($tracker->recipients()->whereKey($member->id)->exists());
        $this->actingAs($member)->get(route('trackers.show', $tracker))->assertForbidden();
        $this->actingAs($team->owner)->post(route('team.leave'))->assertForbidden();
    }

    public function test_each_member_chooses_their_own_emails_for_a_shared_tracker(): void
    {
        Notification::fake();
        $team = $this->teamOnPlan($this->business);
        $tracker = Tracker::factory()->for($team->owner)->create();
        $member = $this->join($team, TeamRole::Member);

        $this->actingAs($member)->patch(route('trackers.update', $tracker), ['email_notifications' => '1'])->assertRedirect();
        $this->actingAs($team->owner)->patch(route('trackers.update', $tracker), ['email_notifications' => '0'])->assertRedirect();

        $this->mock(NewsSearch::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')->andReturn(collect([
                ['title' => 'Haber', 'url' => 'https://a.test/1', 'source_name' => 'AA', 'published_at' => CarbonImmutable::now()],
            ]));
            $mock->shouldReceive('withDetails')->andReturnArg(0);
        });
        (new RunTracker($tracker))->handle(app(NewsSearch::class));

        Notification::assertSentTo($member, NewArticlesFound::class);
        Notification::assertNotSentTo($team->owner, NewArticlesFound::class);
    }

    public function test_downgrading_the_owner_drops_the_newest_members_over_the_seat_limit(): void
    {
        $team = $this->teamOnPlan($this->business);
        $first = $this->join($team, TeamRole::Member);
        $this->travel(1)->minutes();
        $second = $this->join($team, TeamRole::Member);
        TeamInvitation::factory()->for($team)->create();
        $this->business->update(['max_members' => 2]);

        $team->owner->fresh()->enforcePlanLimits();

        $this->assertTrue($first->fresh()->team->is($team));
        $this->assertNull($second->fresh()->team_id);
        $this->assertDatabaseCount('team_invitations', 0);
    }

    public function test_team_members_cannot_buy_a_plan(): void
    {
        $team = $this->teamOnPlan($this->business);
        $member = $this->join($team, TeamRole::Member);

        $this->actingAs($member)->get(route('billing.checkout', $this->pro))->assertSessionHasErrors('payment');
    }

    public function test_team_page_lists_members_and_pending_invitations(): void
    {
        $team = $this->teamOnPlan($this->business);
        $member = $this->join($team, TeamRole::Admin);
        TeamInvitation::factory()->for($team)->create(['email' => 'bekleyen@example.com']);

        $this->actingAs($member)->get(route('team.index'))
            ->assertOk()
            ->assertSee($team->owner->email)
            ->assertSee($member->email)
            ->assertSee('bekleyen@example.com')
            ->assertSee('3 / 5');
    }

    private function teamOnPlan(Plan $plan): Team
    {
        return Team::factory()->for(User::factory()->state(['plan_id' => $plan->id]), 'owner')->create();
    }

    private function join(Team $team, TeamRole $role): User
    {
        $user = User::factory()->create();
        $user->joinTeam($team, $role);

        return $user->fresh();
    }
}
