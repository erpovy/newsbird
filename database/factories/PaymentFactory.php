<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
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
            'subscription_id' => fn (array $attributes) => Subscription::factory()->state(['user_id' => $attributes['user_id']]),
            'plan_name' => 'Pro',
            'amount' => 14900,
            'status' => PaymentStatus::Paid,
            'iyzico_order_reference' => (string) Str::uuid(),
        ];
    }

    /**
     * A charge iyzico could not collect.
     */
    public function failed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => PaymentStatus::Failed]);
    }
}
