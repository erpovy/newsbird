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
            ['name' => 'Anadolu Ajansı', 'domain' => 'aa.com.tr', 'feed_url' => null],
            ['name' => 'BBC', 'domain' => 'bbc.com', 'feed_url' => 'https://feeds.bbci.co.uk/turkce/rss.xml'],
            ['name' => 'DW', 'domain' => 'dw.com', 'feed_url' => 'https://rss.dw.com/xml/rss-tur-all'],
            ['name' => 'Euronews', 'domain' => 'euronews.com', 'feed_url' => 'https://tr.euronews.com/rss'],
            ['name' => 'NTV', 'domain' => 'ntv.com.tr', 'feed_url' => 'https://www.ntv.com.tr/gundem.rss'],
            ['name' => 'TRT Haber', 'domain' => 'trthaber.com', 'feed_url' => null],
            ['name' => 'CNN Türk', 'domain' => 'cnnturk.com', 'feed_url' => null],
            ['name' => 'Bloomberg HT', 'domain' => 'bloomberght.com', 'feed_url' => null],
            ['name' => 'Reuters', 'domain' => 'reuters.com', 'feed_url' => null],
            ['name' => 'Associated Press', 'domain' => 'apnews.com', 'feed_url' => null],
            ['name' => 'The Guardian', 'domain' => 'theguardian.com', 'feed_url' => null],
            ['name' => 'Bloomberg', 'domain' => 'bloomberg.com', 'feed_url' => null],
            ['name' => 'Hürriyet', 'domain' => 'hurriyet.com.tr', 'feed_url' => null],
            ['name' => 'Milliyet', 'domain' => 'milliyet.com.tr', 'feed_url' => null],
            ['name' => 'Sabah', 'domain' => 'sabah.com.tr', 'feed_url' => null],
            ['name' => 'Habertürk', 'domain' => 'haberturk.com', 'feed_url' => null],
            ['name' => 'Sözcü', 'domain' => 'sozcu.com.tr', 'feed_url' => null],
            ['name' => 'Cumhuriyet', 'domain' => 'cumhuriyet.com.tr', 'feed_url' => null],
            ['name' => 'Demirören Haber Ajansı', 'domain' => 'dha.com.tr', 'feed_url' => null],
            ['name' => 'İhlas Haber Ajansı', 'domain' => 'iha.com.tr', 'feed_url' => null],
            ['name' => 'T24', 'domain' => 't24.com.tr', 'feed_url' => null],
            ['name' => 'BirGün', 'domain' => 'birgun.net', 'feed_url' => null],
            ['name' => 'Yeni Şafak', 'domain' => 'yenisafak.com', 'feed_url' => null],
            ['name' => 'Haber7', 'domain' => 'haber7.com', 'feed_url' => null],
            ['name' => 'A Haber', 'domain' => 'ahaber.com.tr', 'feed_url' => null],
            ['name' => 'Star', 'domain' => 'star.com.tr', 'feed_url' => null],
            ['name' => 'Karar', 'domain' => 'karar.com', 'feed_url' => null],
            ['name' => 'Dünya', 'domain' => 'dunya.com', 'feed_url' => null],
            ['name' => 'Ekonomim', 'domain' => 'ekonomim.com', 'feed_url' => null],
            ['name' => 'Independent Türkçe', 'domain' => 'indyturk.com', 'feed_url' => null],
            ['name' => 'Gazete Vatan', 'domain' => 'gazetevatan.com', 'feed_url' => null],
            ['name' => 'Halk TV', 'domain' => 'halktv.com.tr', 'feed_url' => null],
            ['name' => 'Diken', 'domain' => 'diken.com.tr', 'feed_url' => null],
        ];

        foreach ($sources as $source) {
            Source::updateOrCreate(['domain' => $source['domain']], $source);
        }
    }
}
