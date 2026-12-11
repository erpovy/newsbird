<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * TBMM's news page lists links that end with their timestamp; TÜİK's institutional news lists dates beside them.
     *
     * @var list<array{name: string, domain: string, listing_url: string, listing_pattern: string}>
     */
    public const SOURCES = [
        ['name' => 'TBMM', 'domain' => 'tbmm.gov.tr', 'listing_url' => 'https://www.tbmm.gov.tr/baskan/haberler', 'listing_pattern' => '#^https://www\.tbmm\.gov\.tr/Haber/[^/?]+-\d{14}$#'],
        ['name' => 'TÜİK', 'domain' => 'tuik.gov.tr', 'listing_url' => 'https://www.tuik.gov.tr/Kurumsal/Haberler', 'listing_pattern' => '#^https://www\.tuik\.gov\.tr/Kurumsal/Haber_Detay\?id=\d+$#'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // A fresh install gets its sources from SourceSeeder.
        if (! DB::table('sources')->exists()) {
            return;
        }

        foreach (self::SOURCES as $source) {
            DB::table('sources')->updateOrInsert(['domain' => $source['domain']], [
                ...$source,
                'feed_url' => null,
                'sitemap_url' => null,
                'crawl_sitemaps' => false,
                'is_active' => true,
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
        DB::table('sources')->whereIn('domain', array_column(self::SOURCES, 'domain'))->delete();
    }
};
