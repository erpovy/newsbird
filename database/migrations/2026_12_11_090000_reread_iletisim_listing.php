<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * İletişim Başkanlığı writes its list dates with spaces ("10 12 2026"), which the first reading did not see,
     * so its links were dated when first seen. Dropping them makes the next feeds:ingest read the list again with dates.
     */
    public function up(): void
    {
        DB::table('feed_items')
            ->whereIn('source_id', DB::table('sources')->where('domain', 'iletisim.gov.tr')->select('id'))
            ->delete();
    }

    public function down(): void
    {
        // The deleted links are read again from the list page.
    }
};
