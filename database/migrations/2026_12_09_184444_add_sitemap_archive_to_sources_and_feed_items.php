<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Multi-language sites list every language in robots.txt, so their Turkish sitemap is set by hand (checked 2026-12-09).
     */
    public const SITEMAPS = [
        'aa.com.tr' => 'https://www.aa.com.tr/tr/Sitemap/index',
        'bbc.com' => 'https://www.bbc.com/turkce/sitemap.xml',
        'dw.com' => 'https://www.dw.com/tr/article-sitemap.xml',
        'euronews.com' => 'https://tr.euronews.com/sitemap/articles.xml',
    ];

    /**
     * English wire services publish millions of articles a year; their archive is not crawled.
     */
    public const NOT_CRAWLED = ['reuters.com', 'apnews.com', 'theguardian.com', 'bloomberg.com'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->string('sitemap_url', 500)->nullable()->after('feed_url');
            $table->boolean('crawl_sitemaps')->default(true)->after('sitemap_url');
        });

        Schema::table('feed_items', function (Blueprint $table) {
            // Sitemap entries carry only a URL and date; the page's own title and date are read when a search shows them.
            $table->boolean('needs_details')->default(false)->after('published_at');
        });

        // MySQL can't search millions of rows with LIKE; SQLite (tests, local) keeps LIKE only.
        if (DB::getDriverName() === 'mysql') {
            Schema::table('feed_items', function (Blueprint $table) {
                $table->fullText('search_text');
            });
        }

        foreach (self::SITEMAPS as $domain => $sitemapUrl) {
            DB::table('sources')->where('domain', $domain)->update(['sitemap_url' => $sitemapUrl]);
        }

        DB::table('sources')->whereIn('domain', self::NOT_CRAWLED)->update(['crawl_sitemaps' => false]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            Schema::table('feed_items', function (Blueprint $table) {
                $table->dropFullText(['search_text']);
            });
        }

        Schema::table('feed_items', function (Blueprint $table) {
            $table->dropColumn('needs_details');
        });

        Schema::table('sources', function (Blueprint $table) {
            $table->dropColumn(['sitemap_url', 'crawl_sitemaps']);
        });
    }
};
