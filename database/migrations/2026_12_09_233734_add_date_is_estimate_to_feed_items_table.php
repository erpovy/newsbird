<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sitemap entries edited after their month carry the edit date as lastmod; such dates are now kept within the
     * file's month, marked as estimates and replaced by the page's date in the background. Every sitemap file is read
     * again so entries already stored with an edit date get the corrected date too.
     */
    public function up(): void
    {
        Schema::table('feed_items', function (Blueprint $table) {
            $table->boolean('date_is_estimate')->default(false)->after('needs_details');
        });

        DB::table('sitemap_files')->whereNotNull('crawled_at')->update(['crawled_at' => null, 'failures' => 0]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('feed_items', function (Blueprint $table) {
            $table->dropColumn('date_is_estimate');
        });
    }
};
