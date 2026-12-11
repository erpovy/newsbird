<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * More government news list pages, read like those added on 2026-12-10.
     *
     * @var list<array{name: string, domain: string, listing_url: string, listing_pattern: string}>
     */
    public const SOURCES = [
        ['name' => 'Adalet Bakanlığı', 'domain' => 'adalet.gov.tr', 'listing_url' => 'https://www.adalet.gov.tr/', 'listing_pattern' => '#^https://www\.adalet\.gov\.tr/[a-z0-9]+(?:-[a-z0-9]+){3,}$#'],
        ['name' => 'Çalışma ve Sosyal Güvenlik Bakanlığı', 'domain' => 'csgb.gov.tr', 'listing_url' => 'https://www.csgb.gov.tr/haberler/', 'listing_pattern' => '#^https://www\.csgb\.gov\.tr/haberler/[^/?]+/$#'],
        ['name' => 'Çevre, Şehircilik ve İklim Değişikliği Bakanlığı', 'domain' => 'csb.gov.tr', 'listing_url' => 'https://csb.gov.tr/haberler', 'listing_pattern' => '#^https://csb\.gov\.tr/haberler/[^/?]+-\d+$#'],
        ['name' => 'Enerji ve Tabii Kaynaklar Bakanlığı', 'domain' => 'enerji.gov.tr', 'listing_url' => 'https://enerji.gov.tr/', 'listing_pattern' => '#^https://enerji\.gov\.tr/haber-detay\?id=\d+$#'],
        ['name' => 'İçişleri Bakanlığı', 'domain' => 'icisleri.gov.tr', 'listing_url' => 'https://www.icisleri.gov.tr/haberler-yeni', 'listing_pattern' => '#^https://www\.icisleri\.gov\.tr/[a-z0-9]+(?:-[a-z0-9]+){3,}-?$#'],
        ['name' => 'Tarım ve Orman Bakanlığı', 'domain' => 'tarimorman.gov.tr', 'listing_url' => 'https://www.tarimorman.gov.tr/HaberArsivi', 'listing_pattern' => '#^https://www\.tarimorman\.gov\.tr/Haber/\d+/[^/?]+$#'],
        ['name' => 'Ticaret Bakanlığı', 'domain' => 'ticaret.gov.tr', 'listing_url' => 'https://ticaret.gov.tr/haberler', 'listing_pattern' => '#^https://ticaret\.gov\.tr/haberler/[^/?]+$#'],
        ['name' => 'Yargıtay', 'domain' => 'yargitay.gov.tr', 'listing_url' => 'https://www.yargitay.gov.tr/category/21/haberler', 'listing_pattern' => '#^https://www\.yargitay\.gov\.tr/sayfa/(?:[^/?-]+-){3,}[^/?]*/\d+$#'],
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
