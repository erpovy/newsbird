<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * The first clean-up missed "Son dakika...", "SON DAKİKA…", "SON DAKİKA HABER |", Sabah's "SON DAKİKA I"
     * and titles with line breaks. The title rules now cover them, so the same clean-up runs again.
     */
    public function up(): void
    {
        (require database_path('migrations/2026_12_10_130000_clean_breaking_news_prefixes_from_titles.php'))->up();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The stripped prefixes and endings were noise and are not kept.
    }
};
