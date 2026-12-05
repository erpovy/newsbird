<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['plan_id', 'status', 'checkout_token', 'iyzico_subscription_reference', 'iyzico_customer_reference', 'current_period_end', 'canceled_at'])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'current_period_end' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Plan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    /**
     * Mark the subscription paid for one more month and give the user its plan.
     */
    public function markPaid(?string $subscriptionReference = null, ?string $customerReference = null): void
    {
        $this->fill([
            'status' => SubscriptionStatus::Active,
            'checkout_token' => null,
            // One day of grace so a renewal webhook arriving late never downgrades the user.
            'current_period_end' => now()->addMonth()->addDay(),
        ]);

        if ($subscriptionReference !== null) {
            $this->fill([
                'iyzico_subscription_reference' => $subscriptionReference,
                'iyzico_customer_reference' => $customerReference,
            ]);
        }

        $this->save();

        $this->user->applyPlan($this->plan);
    }

    /**
     * A recurring charge failed: drop the user to the default plan.
     */
    public function markUnpaid(): void
    {
        $this->update(['status' => SubscriptionStatus::Unpaid]);
        $this->user->applyPlan(Plan::default());
    }

    /**
     * Stop the subscription for good and downgrade the user if they still hold its plan.
     */
    public function end(): void
    {
        $this->update(['status' => SubscriptionStatus::Ended]);

        if ($this->user->plan_id === $this->plan_id) {
            $this->user->applyPlan(Plan::default());
        }
    }
}
