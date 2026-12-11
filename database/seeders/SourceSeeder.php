<?php

namespace Database\Seeders;

use App\Models\Source;
use Illuminate\Database\Seeder;

class SourceSeeder extends Seeder
{
    /**
     * Seed the trusted news sources whitelist.
     */
    public function run(): void
    {
        $sources = [
            ['name' => 'Anadolu Ajansı', 'domain' => 'aa.com.tr', 'feed_url' => 'https://www.aa.com.tr/tr/rss/default?cat=guncel'],
            ['name' => 'BBC', 'domain' => 'bbc.com', 'feed_url' => 'https://feeds.bbci.co.uk/turkce/rss.xml'],
            ['name' => 'DW', 'domain' => 'dw.com', 'feed_url' => 'https://rss.dw.com/xml/rss-tur-all'],
            ['name' => 'Euronews', 'domain' => 'euronews.com', 'feed_url' => 'https://tr.euronews.com/rss'],
            ['name' => 'NTV', 'domain' => 'ntv.com.tr', 'feed_url' => 'https://www.ntv.com.tr/gundem.rss'],
            ['name' => 'TRT Haber', 'domain' => 'trthaber.com', 'feed_url' => 'https://www.trthaber.com/sondakika.rss'],
            ['name' => 'CNN Türk', 'domain' => 'cnnturk.com', 'feed_url' => 'https://www.cnnturk.com/feed/rss/all/news'],
            ['name' => 'Bloomberg HT', 'domain' => 'bloomberght.com', 'feed_url' => 'https://www.bloomberght.com/rss/tum-haberler.xml'],
            ['name' => 'Reuters', 'domain' => 'reuters.com', 'feed_url' => null],
            ['name' => 'Associated Press', 'domain' => 'apnews.com', 'feed_url' => null],
            ['name' => 'The Guardian', 'domain' => 'theguardian.com', 'feed_url' => null],
            ['name' => 'Bloomberg', 'domain' => 'bloomberg.com', 'feed_url' => 'https://www.bloomberg.com/feeds/markets/news.rss'],
            ['name' => 'Hürriyet', 'domain' => 'hurriyet.com.tr', 'feed_url' => 'https://www.hurriyet.com.tr/rss/gundem'],
            ['name' => 'Milliyet', 'domain' => 'milliyet.com.tr', 'feed_url' => 'https://www.milliyet.com.tr/rss/rssnew/sondakikarss.xml'],
            ['name' => 'Sabah', 'domain' => 'sabah.com.tr', 'feed_url' => 'https://www.sabah.com.tr/rss/sondakika.xml'],
            ['name' => 'Habertürk', 'domain' => 'haberturk.com', 'feed_url' => 'https://www.haberturk.com/rss'],
            ['name' => 'Sözcü', 'domain' => 'sozcu.com.tr', 'feed_url' => 'https://www.sozcu.com.tr/rss/tum-haberler.xml'],
            ['name' => 'Cumhuriyet', 'domain' => 'cumhuriyet.com.tr', 'feed_url' => 'https://www.cumhuriyet.com.tr/rss'],
            ['name' => 'Demirören Haber Ajansı', 'domain' => 'dha.com.tr', 'feed_url' => null],
            ['name' => 'İhlas Haber Ajansı', 'domain' => 'iha.com.tr', 'feed_url' => null],
            ['name' => 'T24', 'domain' => 't24.com.tr', 'feed_url' => null],
            ['name' => 'BirGün', 'domain' => 'birgun.net', 'feed_url' => 'https://www.birgun.net/rss/home'],
            ['name' => 'Yeni Şafak', 'domain' => 'yenisafak.com', 'feed_url' => 'https://www.yenisafak.com/rss?category=gundem'],
            ['name' => 'Haber7', 'domain' => 'haber7.com', 'feed_url' => 'https://i12.haber7.net/sondakika/newsstand/latest.xml'],
            ['name' => 'A Haber', 'domain' => 'ahaber.com.tr', 'feed_url' => 'https://www.ahaber.com.tr/rss/anasayfa.xml'],
            ['name' => 'Star', 'domain' => 'star.com.tr', 'feed_url' => 'https://www.star.com.tr/rss/rss.asp'],
            ['name' => 'Karar', 'domain' => 'karar.com', 'feed_url' => 'https://www.karar.com/service/rss.php'],
            ['name' => 'Dünya', 'domain' => 'dunya.com', 'feed_url' => 'https://www.dunya.com/rss'],
            ['name' => 'Ekonomim', 'domain' => 'ekonomim.com', 'feed_url' => 'https://www.ekonomim.com/export/rss'],
            ['name' => 'Independent Türkçe', 'domain' => 'indyturk.com', 'feed_url' => 'https://www.indyturk.com/rss.xml'],
            ['name' => 'Gazete Vatan', 'domain' => 'gazetevatan.com', 'feed_url' => 'https://www.gazetevatan.com/rss/gundem.xml'],
            ['name' => 'Halk TV', 'domain' => 'halktv.com.tr', 'feed_url' => 'https://halktv.com.tr/export/rss'],
            ['name' => 'Diken', 'domain' => 'diken.com.tr', 'feed_url' => 'https://www.diken.com.tr/feed/'],
        ];

        $migration = require database_path('migrations/2026_12_09_184444_add_sitemap_archive_to_sources_and_feed_items.php');

        foreach ($sources as $source) {
            Source::updateOrCreate(['domain' => $source['domain']], [
                ...$source,
                'sitemap_url' => $migration::SITEMAPS[$source['domain']] ?? null,
                'crawl_sitemaps' => ! in_array($source['domain'], $migration::NOT_CRAWLED, true),
            ]);
        }

        $governmentSites = require database_path('migrations/2026_12_10_170000_add_government_listing_sources.php');
        $moreGovernmentSites = require database_path('migrations/2026_12_11_100000_add_more_government_listing_sources.php');
        $parliamentAndStatistics = require database_path('migrations/2026_12_11_130000_add_tbmm_and_tuik_news_sources.php');

        foreach ([...$governmentSites::SOURCES, ...$moreGovernmentSites::SOURCES, ...$parliamentAndStatistics::SOURCES] as $source) {
            Source::updateOrCreate(['domain' => $source['domain']], [...$source, 'feed_url' => null, 'crawl_sitemaps' => false]);
        }

        $regulators = require database_path('migrations/2026_12_11_120000_add_regulator_news_sources.php');

        foreach ($regulators::SOURCES as $source) {
            Source::updateOrCreate(['domain' => $source['domain']], [...$source, 'crawl_sitemaps' => false]);
        }
    }
}
