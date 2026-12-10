<?php

use App\Services\SitemapArchive;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const CHUNK = 1000;

    /**
     * Pages listed by the sitemaps SitemapArchive now skips. News on these sites ends in an article id
     * ("/ekonomi/altin-fiyatlari-yukseldi-4881790"), so these sections never match a news article.
     */
    private const NON_NEWS_PAGES = [
        'https://www.yenisafak.com/ekonomi/hisse/%',
        'https://www.yenisafak.com/ekonomi/yatirim-fonlari/%',
        'https://www.yenisafak.com/ekonomi/banka-gise-kurlari%',
        'https://www.yenisafak.com/ekonomi/altin/%',
        'https://www.yenisafak.com/ekonomi/doviz/%',
        'https://www.yenisafak.com/ekonomi/borsa/%',
        'https://www.yenisafak.com/ekonomi/emtia/%',
        'https://www.yenisafak.com/ekonomi/kripto/%',
        'https://www.yenisafak.com/hadisler/%',
        'https://www.yenisafak.com/fetvalar/%',
        'https://www.yenisafak.com/ruya-tabirleri/%',
        'https://www.yenisafak.com/dualar/%',
        'https://www.yenisafak.com/namaz-vakitleri/%',
        'https://www.yenisafak.com/reel/%',
        'https://www.yenisafak.com/spor/futbol/%',
        'https://www.haberturk.com/ekonomi/borsa/%',
        'https://www.haberturk.com/ekonomi/piyasa/%',
        'https://www.haberturk.com/ekonomi/altin/%',
        'https://www.bloomberght.com/borsa/hisse/%',
        'https://www.bloomberght.com/borsa/endeks/%',
        'https://www.bloomberght.com/doviz/parite/%',
        'https://www.bloomberght.com/emtia/%',
        'https://www.sabah.com.tr/astroloji%',
        'https://www.sabah.com.tr/sozluk%',
        'https://www.sabah.com.tr/bilmeceler%',
        'https://www.sabah.com.tr/son-depremler%',
        'https://www.sabah.com.tr/hesaplama-araclari%',
        'https://www.sabah.com.tr/%-sinif-takdir-tesekkur-hesaplama',
        'https://www.sabah.com.tr/video/canli-yayin%',
        'https://www.sabah.com.tr/apara/canli-yayin%',
    ];

    /**
     * Sabah's single calculator and lottery pages; listed one by one because news slugs can share their words.
     */
    private const SABAH_PAGES = [
        'kdv-hesaplama', 'yas-hesaplama', 'yuzde-hesaplama', 'gebelik-hesaplama', 'adet-gunu-hesaplama', 'ay-burcu-hesaplama',
        'yukselen-burc-hesaplama', 'motorlu-tasitlar-vergisi-mtv-hesaplama', 'gunluk-kalori-ihtiyaci-hesaplama', 'takdir-tesekkur-hesaplama',
        'sans-oyunlari-sonuclari', 'on-numara-sonuclari', 'sans-topu-sonuclari', 'sayisal-loto-sonuclari', 'super-loto-sonuclari', 'milli-piyango-sonuclari',
    ];

    /**
     * Stock quotes, prayer times, fixtures, calculators and section pages came in through sitemaps that are now
     * skipped; they are dropped from the index, tracker articles and saved searches, and their sitemaps from the crawl.
     */
    public function up(): void
    {
        $urls = collect();

        DB::table('feed_items')->select(['id', 'url'])->where(fn (Builder $query) => $this->nonNews($query))
            ->chunkById(self::CHUNK, function (Collection $rows) use ($urls): void {
                $urls->push(...$rows->pluck('url'));
                DB::table('feed_items')->whereIn('id', $rows->pluck('id'))->delete();
            });

        DB::table('articles')->where(fn (Builder $query) => $this->nonNews($query))->delete();

        $hashes = $urls->map(fn (string $url): string => sha1($url))->flip();

        DB::table('archive_searches')->select(['id', 'results'])->chunkById(self::CHUNK, function (Collection $rows) use ($hashes): void {
            foreach ($rows as $row) {
                $results = json_decode((string) $row->results, true) ?: [];
                $kept = array_values(array_filter($results, fn (array $result): bool => ! $hashes->has(sha1($result['url']))));

                // Updated directly so saved searches keep their place in the "recent" list.
                if (count($kept) !== count($results)) {
                    DB::table('archive_searches')->where('id', $row->id)->update(['results' => json_encode($kept)]);
                }
            }
        });

        DB::table('sitemap_files')->select(['id', 'url'])->chunkById(self::CHUNK, function (Collection $rows): void {
            $skipped = $rows->filter(fn (object $row): bool => SitemapArchive::skipsSitemap($row->url))->pluck('id');
            DB::table('sitemap_files')->whereIn('id', $skipped)->delete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The dropped pages were not news; sitemaps that list them are no longer crawled.
    }

    private function nonNews(Builder $query): void
    {
        foreach (self::NON_NEWS_PAGES as $pattern) {
            $query->orWhere('url', 'like', $pattern);
        }

        $query->orWhereIn('url', array_map(fn (string $page): string => "https://www.sabah.com.tr/{$page}", self::SABAH_PAGES));

        // DW section pages ("/tr/gündem") have one path segment; its articles have more ("/tr/slug/a-123").
        $query->orWhere(fn (Builder $dw) => $dw->where('url', 'like', 'https://www.dw.com/tr/%')->where('url', 'not like', 'https://www.dw.com/tr/%/%'));
    }
};
