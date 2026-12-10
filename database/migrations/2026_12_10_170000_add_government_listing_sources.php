<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Government sites publish no news feed or news sitemap; their news list page is read instead.
     * A pattern matches the site's article links: an id, or a slug of many words, tells them from menu links ("dr-yasin-erkoc").
     *
     * @var list<array{name: string, domain: string, listing_url: string, listing_pattern: string}>
     */
    public const SOURCES = [
        ['name' => 'Cumhurbaşkanlığı', 'domain' => 'tccb.gov.tr', 'listing_url' => 'https://www.tccb.gov.tr/haberler/', 'listing_pattern' => '#^https://www\.tccb\.gov\.tr/haberler/\d+/\d+/#'],
        ['name' => 'İletişim Başkanlığı', 'domain' => 'iletisim.gov.tr', 'listing_url' => 'https://www.iletisim.gov.tr/turkce/haberler', 'listing_pattern' => '#^https://www\.iletisim\.gov\.tr/turkce/haberler/detay/[^/?]+$#'],
        ['name' => 'Aile ve Sosyal Hizmetler Bakanlığı', 'domain' => 'aile.gov.tr', 'listing_url' => 'https://www.aile.gov.tr/haberler', 'listing_pattern' => '#^https://www\.aile\.gov\.tr/haberler/(?:[^/?-]+-){3,}[^/?]*/$#'],
        ['name' => 'Gençlik ve Spor Bakanlığı', 'domain' => 'gsb.gov.tr', 'listing_url' => 'https://www.gsb.gov.tr/tr/haberler', 'listing_pattern' => '#^https://www\.gsb\.gov\.tr/tr/haber-detay/\d+-#'],
        ['name' => 'Kültür ve Turizm Bakanlığı', 'domain' => 'ktb.gov.tr', 'listing_url' => 'https://basin.ktb.gov.tr/', 'listing_pattern' => '#^https://basin\.ktb\.gov\.tr/TR-\d+/(?:[^/-]+-){5,}[^/]*\.html$#'],
        ['name' => 'Sağlık Bakanlığı', 'domain' => 'saglik.gov.tr', 'listing_url' => 'https://www.saglik.gov.tr/TR-84146/haberler.html', 'listing_pattern' => '#^https://www\.saglik\.gov\.tr/TR-\d+/(?:[^/-]+-){6,}[^/]*\.html$#'],
        ['name' => 'Ulaştırma ve Altyapı Bakanlığı', 'domain' => 'uab.gov.tr', 'listing_url' => 'https://www.uab.gov.tr/haberler/', 'listing_pattern' => '#^https://www\.uab\.gov\.tr/haberler/(?:[^/?-]+-){2,}[^/?]*/$#'],
        ['name' => 'Dışişleri Bakanlığı', 'domain' => 'mfa.gov.tr', 'listing_url' => 'https://www.mfa.gov.tr/default.tr.mfa', 'listing_pattern' => '#^https://www\.mfa\.gov\.tr/(?:[^/.-]+-){3,}[^/.]*\.tr\.mfa$#'],
        ['name' => 'Resmî Gazete', 'domain' => 'resmigazete.gov.tr', 'listing_url' => 'https://www.resmigazete.gov.tr/', 'listing_pattern' => '#^https://www\.resmigazete\.gov\.tr/eskiler/\d{4}/\d{2}/\d{8}-\d+\.htm$#'],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('sources', 'listing_url')) {
            Schema::table('sources', function (Blueprint $table): void {
                $table->string('listing_url', 500)->nullable()->after('sitemap_url');
                $table->string('listing_pattern')->nullable()->after('listing_url');
            });
        }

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

        Schema::table('sources', function (Blueprint $table): void {
            $table->dropColumn(['listing_url', 'listing_pattern']);
        });
    }
};
