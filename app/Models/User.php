<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Enums\TeamRole;
use App\Enums\TrackerInterval;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

#[Fillable(['name', 'email', 'password', 'plan_id'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'is_super_admin' => 'boolean',
            'suspended_at' => 'datetime',
            'team_role' => TeamRole::class,
            'joined_team_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * @return HasOne<Team, $this>
     */
    public function ownedTeam(): HasOne
    {
        return $this->hasOne(Team::class, 'owner_id');
    }

    /**
     * The account whose plan, limits and trackers this user works with: the team owner, or the user themself.
     */
    public function account(): self
    {
        return $this->isTeamGuest() ? $this->team->owner : $this;
    }

    /**
     * Whether the user is on someone else's team (admin or member, not owner).
     */
    public function isTeamGuest(): bool
    {
        return $this->team_id !== null && $this->team_role !== TeamRole::Owner;
    }

    /**
     * Whether the user may invite and remove people on their team.
     */
    public function managesTeam(): bool
    {
        return $this->team_id !== null && $this->team_role->managesMembers();
    }

    /**
     * Shared trackers this user gets e-mails for.
     *
     * @return BelongsToMany<Tracker, $this>
     */
    public function notifyingTrackers(): BelongsToMany
    {
        return $this->belongsToMany(Tracker::class, 'tracker_recipients');
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * @return HasMany<Tracker, $this>
     */
    public function trackers(): HasMany
    {
        return $this->hasMany(Tracker::class);
    }

    /**
     * @return HasManyThrough<Article, Tracker, $this>
     */
    public function articles(): HasManyThrough
    {
        return $this->hasManyThrough(Article::class, Tracker::class);
    }

    /**
     * @return HasMany<ArchiveSearch, $this>
     */
    public function archiveSearches(): HasMany
    {
        return $this->hasMany(ArchiveSearch::class);
    }

    /**
     * @return HasMany<Subscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * The most recent subscription that went past checkout.
     *
     * @return HasOne<Subscription, $this>
     */
    public function latestSubscription(): HasOne
    {
        return $this->hasOne(Subscription::class)->ofMany(
            ['id' => 'max'],
            fn ($query) => $query->where('status', '!=', SubscriptionStatus::Pending),
        );
    }

    /**
     * The subscription that is still charging the user's card, if any.
     */
    public function activeSubscription(): ?Subscription
    {
        return $this->subscriptions()
            ->where('status', SubscriptionStatus::Active)
            ->whereNotNull('iyzico_subscription_reference')
            ->latest()
            ->first();
    }

    /**
     * Switch to a plan and bring existing trackers within its limits:
     * too-fast intervals are slowed down and trackers over the limit are paused (newest first).
     */
    public function applyPlan(?Plan $plan): void
    {
        $this->update(['plan_id' => $plan?->id]);
        $this->enforcePlanLimits();
    }

    /**
     * Bring trackers and team seats within the current plan. On a smaller plan, the newest
     * team members beyond the seat limit leave the team and pending invitations are withdrawn.
     */
    public function enforcePlanLimits(): void
    {
        $plan = $this->currentPlan();
        $team = $this->ownedTeam;

        if ($team !== null) {
            $team->members()
                ->where('id', '!=', $this->id)
                ->orderBy('joined_team_at')
                ->orderBy('id')
                ->get()
                ->slice(max(0, $plan->max_members - 1))
                ->each(fn (self $guest) => $guest->leaveTeam());

            if (! $team->hasFreeSeat()) {
                $team->invitations()->delete();
            }
        }

        $this->trackers()
            ->where('interval_hours', '<', $plan->min_interval_hours)
            ->update(['interval_hours' => TrackerInterval::allowedFor($plan->min_interval_hours)[0]->value]);

        $this->trackers()
            ->where('is_active', true)
            ->orderBy('id')
            ->pluck('id')
            ->slice($plan->max_trackers)
            ->whenNotEmpty(fn ($ids) => $this->trackers()->whereIn('id', $ids)->update(['is_active' => false]));
    }

    /**
     * The user's plan, falling back to the default plan.
     */
    public function currentPlan(): Plan
    {
        if ($this->isTeamGuest()) {
            return $this->team->owner->currentPlan();
        }

        return $this->plan ?? Plan::default() ?? new Plan([
            'name' => 'Ücretsiz',
            'slug' => 'free',
            'price_monthly' => 0,
            'max_trackers' => 1,
            'max_members' => 1,
            'min_interval_hours' => 12,
        ]);
    }

    /**
     * Whether another tracker fits the account's plan.
     */
    public function canCreateTracker(): bool
    {
        $account = $this->account();

        return $account->trackers()->count() < $account->currentPlan()->max_trackers;
    }

    /**
     * Join a team: the user's own trackers become the team's, and the owner's limits apply to them.
     */
    public function joinTeam(Team $team, TeamRole $role): void
    {
        $this->forceFill(['team_id' => $team->id, 'team_role' => $role, 'joined_team_at' => now()])->save();
        $this->trackers()->update(['user_id' => $team->owner_id]);
        $this->setRelation('team', $team);

        $team->owner->enforcePlanLimits();
    }

    /**
     * Leave a team. Shared trackers stay with the team and stop e-mailing this user.
     */
    public function leaveTeam(): void
    {
        $ownerId = $this->team?->owner_id;

        if ($ownerId !== null) {
            $this->notifyingTrackers()->detach(Tracker::where('user_id', $ownerId)->pluck('id'));
        }

        $this->forceFill(['team_id' => null, 'team_role' => null, 'joined_team_at' => null])->save();
        $this->unsetRelation('team');
    }
}
