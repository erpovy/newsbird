<?php

namespace Database\Factories;

use App\Enums\TrackerInterval;
use App\Models\Tracker;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tracker>
 */
class TrackerFactory extends Factory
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
            'query' => fake()->words(2, true),
            'interval_hours' => TrackerInterval::SixHours,
            'is_active' => true,
            'next_run_at' => null,
        ];
    }

    /**
     * The owner gets e-mails by default, like a tracker created from the dashboard.
     */
    public function configure(): static
    {
        return $this->afterCreating(fn (Tracker $tracker) => $tracker->recipients()->attach($tracker->user_id));
    }

    /**
     * A tracker nobody gets e-mails for.
     */
    public function withoutEmails(): static
    {
        return $this->afterCreating(fn (Tracker $tracker) => $tracker->recipients()->detach());
    }
}
