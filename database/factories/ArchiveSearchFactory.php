<?php

namespace Database\Factories;

use App\Models\ArchiveSearch;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArchiveSearch>
 */
class ArchiveSearchFactory extends Factory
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
            'from_date' => '2024-01-01',
            'to_date' => '2024-01-31',
            'results' => [],
        ];
    }
}
