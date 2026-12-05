<?php

namespace Database\Seeders;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([PlanSeeder::class, SourceSeeder::class]);

        if (app()->isLocal()) {
            User::factory()->admin()->create([
                'name' => 'Test Admin',
                'email' => 'test@example.com',
                'plan_id' => Plan::where('slug', 'business')->value('id'),
            ]);
        }
    }
}
