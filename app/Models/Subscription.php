<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['plan_id', 'status', 'payment_method', 'months', 'amount', 'bank_reference', 'reminded_at', 'checkout_token', 'iyzico_subscription_reference', 'iyzico_customer_reference', 'current_period_end', 'canceled_at'])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    /**
     * @var array<string, string>
     */
    protected $attributes = [
        'payment_method' => 'iyzico',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'payment_method' => PaymentMethod::class,
            'months' => 'integer',
            'amount' => 'integer',
            'current_period_end' => 'datetime',
            'reminded_at' => 'datetime',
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
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * Record a charge for the payment history. Calling again with the same order reference only updates its status.
     * The first charge is recorded at checkout without a reference; its success webhook then claims that row.
     */
    public function recordPayment(PaymentStatus $status, ?string $orderReference = null, ?int $amount = null): Payment
    {
        $payment = $orderReference === null ? null : $this->payments()->firstWhere('iyzico_order_reference', $orderReference);

        if ($payment === null && $orderReference !== null && $status === PaymentStatus::Paid) {
            $payment = $this->payments()->whereNull('iyzico_order_reference')->first();
        }

        if ($payment !== null) {
            $payment->update(['status' => $status, 'iyzico_order_reference' => $orderReference]);

            return $payment;
        }

        return $this->payments()->create([
            'user_id' => $this->user_id,
            'plan_name' => $this->plan->name,
            'amount' => $amount ?? $this->plan->price_monthly,
            'status' => $status,
            'iyzico_order_reference' => $orderReference,
        ]);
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
