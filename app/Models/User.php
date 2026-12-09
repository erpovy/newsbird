<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use App\Enums\TrackerInterval;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'plan_id'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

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
            'suspended_at' => 'datetime',
        ];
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
        $plan = $this->currentPlan();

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
        return $this->plan ?? Plan::default() ?? new Plan([
            'name' => 'Ücretsiz',
            'slug' => 'free',
            'price_monthly' => 0,
            'max_trackers' => 1,
            'min_interval_hours' => 12,
        ]);
    }

    /**
     * Whether the user may create another tracker under their plan.
     */
    public function canCreateTracker(): bool
    {
        return $this->trackers()->count() < $this->currentPlan()->max_trackers;
    }
}
