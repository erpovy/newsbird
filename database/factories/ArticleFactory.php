<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\Tracker;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $url = fake()->unique()->url();

        return [
            'tracker_id' => Tracker::factory(),
            'title' => fake()->sentence(),
            'url' => $url,
            'url_hash' => sha1($url),
            'source_name' => fake()->company(),
            'published_at' => fake()->dateTimeBetween('-1 day'),
        ];
    }
}
