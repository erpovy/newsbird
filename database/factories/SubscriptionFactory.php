<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'plan_id' => Plan::factory()->state(['price_monthly' => 14900, 'iyzico_pricing_plan_reference' => (string) Str::uuid()]),
            'status' => SubscriptionStatus::Active,
            'iyzico_subscription_reference' => (string) Str::uuid(),
            'iyzico_customer_reference' => (string) Str::uuid(),
            'current_period_end' => now()->addMonth(),
        ];
    }

    /**
     * A checkout that has been started but not paid.
     */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Pending,
            'checkout_token' => (string) Str::uuid(),
            'iyzico_subscription_reference' => null,
            'iyzico_customer_reference' => null,
            'current_period_end' => null,
        ]);
    }

    /**
     * A bank transfer order waiting for an admin to confirm the money arrived.
     */
    public function bankTransfer(int $months = 1): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Pending,
            'payment_method' => PaymentMethod::BankTransfer,
            'months' => $months,
            'amount' => 14900 * $months,
            'bank_reference' => 'NB-'.Str::upper(Str::random(6)),
            'iyzico_subscription_reference' => null,
            'iyzico_customer_reference' => null,
            'current_period_end' => null,
        ]);
    }
}
