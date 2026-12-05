<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    /**
     * Seed the subscription plans.
     */
    public function run(): void
    {
        $plans = [
            ['slug' => 'free', 'name' => 'Ücretsiz', 'price_monthly' => 0, 'max_trackers' => 2, 'min_interval_hours' => 12, 'is_default' => true, 'sort_order' => 1],
            ['slug' => 'pro', 'name' => 'Pro', 'price_monthly' => 14900, 'max_trackers' => 15, 'min_interval_hours' => 3, 'is_default' => false, 'sort_order' => 2],
            ['slug' => 'business', 'name' => 'Business', 'price_monthly' => 49900, 'max_trackers' => 100, 'min_interval_hours' => 1, 'is_default' => false, 'sort_order' => 3],
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
