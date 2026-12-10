<?php

namespace Tests\Feature;

use App\Models\FeedItem;
use App\Models\Source;
use App\Models\User;
use App\Services\ListingPages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ListingPagesTest extends TestCase
{
    use RefreshDatabase;

    private const LISTING = <<<'HTML'
        <html><body>
        <a href="/haberler/hakkimizda/">Hakkımızda sayfası uzun bir menü</a>
        <dl><dt>09.12.2026</dt><dd><a href="/haberler/410/167299/erdogan-cenaze-torenine-katildi">Cumhurbaşkanı Erdoğan cenaze t&#246;renine katıldı</a></dd></dl>
        <a href="/haberler/410/167291/savunma-kapasitesi"><img src="x.jpg"></a>
        <a href="https://www.ornek.gov.tr/haberler/410/167291/savunma-kapasitesi#yorum" title="Savunma kapasitemizi güçlendiriyoruz">
            <span>9 Aralık 2026</span><h2>Başka metin</h2></a>
        <a href="/haberler/410/167280/kabine-toplandi"><span class="t">Kabine toplandı, kararlar açıklandı 8 Aralık 2026</span><p>Uzun özet metni burada yer alıyor ve başlık değil.</p></a>
        <a href="/haberler/410/167270/aile-haberi"><span>08.12.2026</span> <span>Bakan Göktaş il müdürleriyle görüştü</span></a>
        <a href="/haberler/410/167260/irak-ziyareti">Bakanımızın Irak'ı Ziyareti, 7-8 Aralık 2026</a>
        <a href="/haberler/410/167250/yonetmelik">–– Basın İlân Kurumu Yönetmeliğinde Değişiklik</a>
        <a href="http://.">Bozuk bir bağlantı da sayfada duruyor</a>
        <a href="https://baska-site.com/haberler/410/1/disari">Başka sitenin haberi burada yer alıyor</a>
        </body></html>
        HTML;

    public function test_stores_article_links_of_a_listing_page_with_their_titles(): void
    {
        $source = $this->source();
        Http::fake(['www.ornek.gov.tr/*' => Http::response(self::LISTING)]);

        $this->assertSame(6, app(ListingPages::class)->ingest());

        $this->assertSame([
            'https://www.ornek.gov.tr/haberler/410/167250/yonetmelik' => 'Basın İlân Kurumu Yönetmeliğinde Değişiklik',
            'https://www.ornek.gov.tr/haberler/410/167260/irak-ziyareti' => "Bakanımızın Irak'ı Ziyareti, 7-8 Aralık 2026",
            'https://www.ornek.gov.tr/haberler/410/167270/aile-haberi' => 'Bakan Göktaş il müdürleriyle görüştü',
            'https://www.ornek.gov.tr/haberler/410/167280/kabine-toplandi' => 'Kabine toplandı, kararlar açıklandı',
            'https://www.ornek.gov.tr/haberler/410/167291/savunma-kapasitesi' => 'Savunma kapasitemizi güçlendiriyoruz',
            'https://www.ornek.gov.tr/haberler/410/167299/erdogan-cenaze-torenine-katildi' => 'Cumhurbaşkanı Erdoğan cenaze törenine katıldı',
        ], FeedItem::orderBy('url')->pluck('title', 'url')->all());
        $item = FeedItem::where('url', 'like', '%kabine-toplandi')->sole();
        $this->assertSame($source->id, $item->source_id);
        $this->assertFalse($item->needs_details);
        $this->assertStringContainsString(' kabine ', $item->search_text);
        $this->assertNotNull($source->fresh()->feed_ok_at);
    }

    public function test_first_reading_marks_dates_as_estimates_and_later_links_as_new(): void
    {
        $this->source();
        Http::fake(['www.ornek.gov.tr/*' => Http::sequence()
            ->push(self::LISTING)
            ->push(str_replace('<body>', '<body><a href="/haberler/410/167300/yeni-haber">Yeni bir haber bugün yayımlandı</a>', self::LISTING))]);
        $this->travelTo(now()->subHour());
        app(ListingPages::class)->ingest();
        $this->travelBack();

        $this->assertSame(1, app(ListingPages::class)->ingest());

        $this->assertSame(6, FeedItem::where('date_is_estimate', true)->count());
        $new = FeedItem::where('url', 'like', '%yeni-haber')->sole();
        $this->assertFalse($new->date_is_estimate);
        $this->assertTrue($new->published_at->greaterThan(now()->subMinute()));
    }

    public function test_reads_pages_sent_in_the_turkish_windows_charset(): void
    {
        $this->source();
        $html = '<html><head><meta http-equiv="Content-Type" content="text/html; charset=windows-1254"></head><body>'
            .'<a href="/haberler/410/1/vergi">'.mb_convert_encoding('Gelir Vergisi Kanununda değişiklik yapıldı', 'Windows-1254', 'UTF-8').'</a></body></html>';
        Http::fake(['www.ornek.gov.tr/*' => Http::response($html)]);

        app(ListingPages::class)->ingest();

        $this->assertSame('Gelir Vergisi Kanununda değişiklik yapıldı', FeedItem::sole()->title);
    }

    public function test_titles_cut_short_by_the_list_take_the_full_title_from_the_article_page(): void
    {
        $this->source();
        Http::fake([
            'www.ornek.gov.tr/haberler/' => Http::response('<a href="/haberler/410/1/kongre">Sağlık Bakanı Memişoğlu 4. Uluslararası ..</a>'
                .'<a href="/haberler/410/2/unesco">BAKAN ERSOY’DAN UNESCO MÜJDESİ! BAKLAVA…</a>'),
            'www.ornek.gov.tr/haberler/410/1/*' => Http::response('<html><head><meta property="og:title" content="Sağlık Bakanı Memişoğlu 4. Uluslararası .."><title>Sağlık Bakanı Memişoğlu 4. Uluslararası GETAT Kongresi’nde Konuştu</title></head><body><h1></h1></body></html>'),
            'www.ornek.gov.tr/haberler/410/2/*' => Http::response('<html><head><title>Kültür Bakanlığı</title></head><body><h1>BAKAN ERSOY’DAN UNESCO MÜJDESİ! BAKLAVA ARTIK DÜNYA MİRASI</h1></body></html>'),
        ]);

        app(ListingPages::class)->ingest();

        $this->assertSame([
            'Sağlık Bakanı Memişoğlu 4. Uluslararası GETAT Kongresi’nde Konuştu',
            'BAKAN ERSOY’DAN UNESCO MÜJDESİ! BAKLAVA ARTIK DÜNYA MİRASI',
        ], FeedItem::orderBy('url')->pluck('title')->all());
    }

    public function test_a_listing_that_cannot_be_read_marks_the_source_failed(): void
    {
        $source = $this->source();
        Http::fake(['www.ornek.gov.tr/*' => Http::response('', 503)]);

        $this->assertSame(0, app(ListingPages::class)->ingest());

        $this->assertSame(1, $source->fresh()->feed_failures);
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.sources.index'))
            ->assertSee('1 kez başarısız');
    }

    #[DataProvider('governmentPages')]
    public function test_government_sources_take_their_news_and_skip_other_pages(string $domain, string $article, string $other): void
    {
        Source::factory()->create(['domain' => 'aa.com.tr']);
        (require database_path('migrations/2026_12_10_170000_add_government_listing_sources.php'))->up();
        $source = Source::where('domain', $domain)->sole();

        $this->assertMatchesRegularExpression($source->listing_pattern, $article);
        $this->assertDoesNotMatchRegularExpression($source->listing_pattern, $other);
        $this->assertFalse($source->crawl_sitemaps);
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function governmentPages(): array
    {
        return [
            'presidency' => ['tccb.gov.tr', 'https://www.tccb.gov.tr/haberler/410/167299/cumhurbaskani-erdogan-eski-adalet-bakani-bozdag-in-tbmm-deki-cenaze-torenine-katildi', 'https://www.tccb.gov.tr/haberler/'],
            'communications' => ['iletisim.gov.tr', 'https://www.iletisim.gov.tr/turkce/haberler/detay/10-aralik-insan-haklari-gunu-mesajlari', 'https://www.iletisim.gov.tr/turkce/duyurular'],
            'family' => ['aile.gov.tr', 'https://www.aile.gov.tr/haberler/bakanimiz-goktas-koruyucu-aile-sisteminin-guclendirilmesi-projesinin-kapanis-toreninde-konustu/', 'https://www.aile.gov.tr/haberler/?page=2'],
            'youth and sports' => ['gsb.gov.tr', 'https://www.gsb.gov.tr/tr/haber-detay/306091-bakan-baktan-fenerbahce-tarfin-icin-tebrik-mesaji', 'https://www.gsb.gov.tr/tr/haberler'],
            'culture' => ['ktb.gov.tr', 'https://basin.ktb.gov.tr/TR-480646/michelin-rehberinde-buyuk-surpriz-turkiyenin-ilk-ulusal-seckisinde-286-restoran-19u-yildizli.html', 'https://basin.ktb.gov.tr/TR-9405/alo-176-iletisim-hatti-burosu.html'],
            'health' => ['saglik.gov.tr', 'https://www.saglik.gov.tr/TR-128773/bakan-memisoglu-hacettepe-universitesi-eczacilik-fakultesi-2026-2027-akademik-yili-onluk-giyme-torenine-katildi.html', 'https://www.saglik.gov.tr/TR-105830/dr-ogr-uyesi-halim-ozcevik.html'],
            'transport' => ['uab.gov.tr', 'https://www.uab.gov.tr/haberler/14-bin-personel-ile-karla-mucadele/', 'https://www.uab.gov.tr/haberler/'],
            'foreign affairs' => ['mfa.gov.tr', 'https://www.mfa.gov.tr/sayin-bakanimizin-irak-i-ziyareti--7-8-aralik-2026-bagdat.tr.mfa', 'https://www.mfa.gov.tr/bakanlik-genel.tr.mfa'],
            'official gazette' => ['resmigazete.gov.tr', 'https://www.resmigazete.gov.tr/eskiler/2026/12/20261210-1.htm', 'https://www.resmigazete.gov.tr/eskiler/2026/12/20261210-2.pdf'],
        ];
    }

    private function source(): Source
    {
        return Source::factory()->create([
            'name' => 'Örnek Bakanlık', 'domain' => 'ornek.gov.tr', 'feed_url' => null, 'crawl_sitemaps' => false,
            'listing_url' => 'https://www.ornek.gov.tr/haberler/', 'listing_pattern' => '#^https://www\.ornek\.gov\.tr/haberler/\d+/\d+/#',
        ]);
    }
}
