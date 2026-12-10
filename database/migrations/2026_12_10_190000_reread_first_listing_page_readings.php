<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The first reading of the government list pages stored every link as published "now", menu links included
     * (Sağlık Bakanlığı's circulars and reports). Dropping what those sources stored makes the next feeds:ingest
     * read each list again as a first reading: news get the day the list shows and menu links are skipped.
     */
    public function up(): void
    {
        DB::table('feed_items')
            ->whereIn('source_id', DB::table('sources')->whereNotNull('listing_url')->select('id'))
            ->delete();
    }

    public function down(): void
    {
        // The deleted links are read again from the list pages.
    }
};
