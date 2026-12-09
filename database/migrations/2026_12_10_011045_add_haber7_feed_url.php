<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Haber7 publishes neither a sitemap nor a feed on its own domain; its breaking-news feed is served from i12.haber7.net.
     */
    public function up(): void
    {
        DB::table('sources')->where('domain', 'haber7.com')->whereNull('feed_url')
            ->update(['feed_url' => 'https://i12.haber7.net/sondakika/newsstand/latest.xml']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        //
    }
};
