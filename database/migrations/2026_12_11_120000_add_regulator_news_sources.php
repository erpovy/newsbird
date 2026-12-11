<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Regulators and MEB: list pages like the other government sites; TCMB through its press release feed.
     * BDDK sends its certificate without the intermediate, which resources/certs supplies.
     *
     * @var list<array{name: string, domain: string, feed_url: ?string, listing_url: ?string, listing_pattern: ?string}>
     */
    public const SOURCES = [
        ['name' => 'BDDK', 'domain' => 'bddk.gov.tr', 'feed_url' => null, 'listing_url' => 'https://www.bddk.gov.tr/Duyuru/Liste/39', 'listing_pattern' => '#^https://www\.bddk\.gov\.tr/Duyuru/Detay/\d+$#'],
        ['name' => 'Rekabet Kurumu', 'domain' => 'rekabet.gov.tr', 'feed_url' => null, 'listing_url' => 'https://www.rekabet.gov.tr/tr/Duyurular', 'listing_pattern' => '#^https://www\.rekabet\.gov\.tr/tr/Duyurular/[^/?]+$#'],
        ['name' => 'Sermaye Piyasası Kurulu', 'domain' => 'spk.gov.tr', 'feed_url' => null, 'listing_url' => 'https://spk.gov.tr/duyurular/basin-duyurulari/{year}', 'listing_pattern' => '#^https://spk\.gov\.tr/duyurular/basin-duyurulari/\d{4}/[^/?]+$#'],
        // Its dated press releases would make the undated news on the same page look like menu links.
        ['name' => 'Millî Eğitim Bakanlığı', 'domain' => 'meb.gov.tr', 'feed_url' => null, 'listing_url' => 'https://www.meb.gov.tr/', 'listing_pattern' => '#^https://www\.meb\.gov\.tr/(?!basin-aciklamasi/)[^/?]+/haber/\d+/tr$#'],
        ['name' => 'Türkiye Cumhuriyet Merkez Bankası', 'domain' => 'tcmb.gov.tr', 'feed_url' => 'https://www.tcmb.gov.tr/wps/wcm/connect/TR/TCMB+TR/Bottom+Menu/Diger/RSS/Basin+Duyurulari', 'listing_url' => null, 'listing_pattern' => null],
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
