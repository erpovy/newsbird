<?php

namespace Database\Factories;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Team>
 */
class TeamFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'name' => fake()->company(),
        ];
    }

    /**
     * The owner is a member of their own team.
     */
    public function configure(): static
    {
        return $this->afterCreating(fn (Team $team) => $team->owner->forceFill([
            'team_id' => $team->id,
            'team_role' => TeamRole::Owner,
            'joined_team_at' => now(),
        ])->save());
    }
}
