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
        ];

        foreach ($sources as $source) {
            Source::updateOrCreate(['domain' => $source['domain']], $source);
        }
    }
}
