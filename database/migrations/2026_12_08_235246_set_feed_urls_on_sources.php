<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * RSS feeds checked on 2026-12-08; only sources without a feed are filled, so admin edits stay.
     */
    public const FEEDS = [
        'aa.com.tr' => 'https://www.aa.com.tr/tr/rss/default?cat=guncel',
        'trthaber.com' => 'https://www.trthaber.com/sondakika.rss',
        'cnnturk.com' => 'https://www.cnnturk.com/feed/rss/all/news',
        'bloomberght.com' => 'https://www.bloomberght.com/rss/tum-haberler.xml',
        'bloomberg.com' => 'https://www.bloomberg.com/feeds/markets/news.rss',
        'hurriyet.com.tr' => 'https://www.hurriyet.com.tr/rss/gundem',
        'milliyet.com.tr' => 'https://www.milliyet.com.tr/rss/rssnew/sondakikarss.xml',
        'sabah.com.tr' => 'https://www.sabah.com.tr/rss/sondakika.xml',
        'haberturk.com' => 'https://www.haberturk.com/rss',
        'sozcu.com.tr' => 'https://www.sozcu.com.tr/rss/tum-haberler.xml',
        'cumhuriyet.com.tr' => 'https://www.cumhuriyet.com.tr/rss',
        'birgun.net' => 'https://www.birgun.net/rss/home',
        'yenisafak.com' => 'https://www.yenisafak.com/rss?category=gundem',
        'ahaber.com.tr' => 'https://www.ahaber.com.tr/rss/anasayfa.xml',
        'star.com.tr' => 'https://www.star.com.tr/rss/rss.asp',
        'karar.com' => 'https://www.karar.com/service/rss.php',
        'dunya.com' => 'https://www.dunya.com/rss',
        'ekonomim.com' => 'https://www.ekonomim.com/export/rss',
        'indyturk.com' => 'https://www.indyturk.com/rss.xml',
        'gazetevatan.com' => 'https://www.gazetevatan.com/rss/gundem.xml',
        'halktv.com.tr' => 'https://halktv.com.tr/export/rss',
        'diken.com.tr' => 'https://www.diken.com.tr/feed/',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (self::FEEDS as $domain => $feedUrl) {
            DB::table('sources')->where('domain', $domain)->whereNull('feed_url')->update(['feed_url' => $feedUrl]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::FEEDS as $domain => $feedUrl) {
            DB::table('sources')->where('domain', $domain)->where('feed_url', $feedUrl)->update(['feed_url' => null]);
        }
    }
};
