<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->boolean('has_archive_search')->default(false)->after('min_interval_hours');
        });

        // Production does not run seeders, so the Premium plan is created here.
        if (DB::table('plans')->where('slug', 'premium')->doesntExist()) {
            DB::table('plans')->insert([
                'slug' => 'premium',
                'name' => 'Premium',
                'price_monthly' => 74900,
                'max_trackers' => 100,
                'min_interval_hours' => 1,
                'has_archive_search' => true,
                'is_default' => false,
                'sort_order' => 4,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('plans')->where('slug', 'premium')->whereNotExists(
            fn ($query) => $query->from('users')->whereColumn('users.plan_id', 'plans.id'),
        )->delete();

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('has_archive_search');
        });
    }
};
