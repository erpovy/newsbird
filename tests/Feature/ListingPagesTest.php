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
        <p>07.12.2026 <a href="/haberler/410/167250/yonetmelik">–– Basın İlân Kurumu Yönetmeliğinde Değişiklik</a></p>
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

    public function test_links_take_the_date_the_list_shows_next_to_them(): void
    {
        $this->source();
        $this->travelTo(now()->setDate(2026, 12, 10)->setTime(15, 30));
        Http::fake(['www.ornek.gov.tr/*' => Http::response(self::LISTING)]);

        app(ListingPages::class)->ingest();

        $dates = FeedItem::orderBy('url')->get()->mapWithKeys(fn (FeedItem $item): array => [basename($item->url) => $item->published_at->format('d.m.Y H:i')])->all();
        $this->assertSame([
            'yonetmelik' => '07.12.2026 00:00',
            'irak-ziyareti' => '08.12.2026 00:00',
            'aile-haberi' => '08.12.2026 00:00',
            'kabine-toplandi' => '08.12.2026 00:00',
            'savunma-kapasitesi' => '09.12.2026 00:00',
            'erdogan-cenaze-torenine-katildi' => '09.12.2026 00:00',
        ], $dates);
        $this->assertSame(0, FeedItem::where('date_is_estimate', true)->count());
    }

    public function test_reads_a_date_written_with_spaces_next_to_the_headline(): void
    {
        $this->source();
        Http::fake(['www.ornek.gov.tr/*' => Http::response('<article><a href="/haberler/410/1/mesaj"><img src="x.jpg"></a>'
            .'<div class="entry__header"><h2><a href="/haberler/410/1/mesaj">İnsan Hakları Günü mesajı yayımlandı</a></h2>'
            .'<ul><li>İletişim Başkanlığı</li><li class="entry__meta-date"> 08 12 2026 </li></ul></div></article>')]);

        app(ListingPages::class)->ingest();

        $this->assertSame('2026-12-08', FeedItem::sole()->published_at->toDateString());
        $this->assertFalse(FeedItem::sole()->date_is_estimate);
    }

    public function test_reads_a_date_with_a_short_month_name(): void
    {
        $this->source();
        Http::fake(['www.ornek.gov.tr/*' => Http::response('<a href="/haberler/410/1/duyuru"><div>02 Ara 2026</div><div>Sermaye piyasasında yeni düzenlemelere ilişkin basın duyurusu</div></a>'
            .'<a href="/haberler/410/2/mayis"><div>5 May. 2026</div><div>Mayıs ayı fon verilerine ilişkin basın duyurusu</div></a>')]);

        app(ListingPages::class)->ingest();

        $this->assertSame(['2026-05-05', '2026-12-02'], FeedItem::orderBy('published_at')->get()->map(fn (FeedItem $item): string => $item->published_at->toDateString())->all());
    }

    public function test_a_label_every_link_shares_gives_way_to_the_heading_of_its_card(): void
    {
        $this->source();
        Http::fake(['www.ornek.gov.tr/*' => Http::response('<div class="card"><a href="/haberler/410/1/asgari" title="Haber detayı için tıklayın."><img src="x.jpg"></a><div class="card-body"><span>16 Aralık 2024, Pazartesi</span><a href="javascript:void(0)" title="Bakanlık">ÇSGB</a><h5 title="Asgari Ücret Tespit Komisyonu ilk toplantısını yaptı">Asgari Ücret Tespit …</h5></div><a href="/haberler/410/1/asgari" title="Haber detayı için tıklayın.">Haber Detay</a></div><div class="card"><a href="/haberler/410/2/kosova" title="Haber detayı için tıklayın."><img src="x.jpg"></a><div class="card-body"><span>2 Aralık 2026, Çarşamba</span><a href="javascript:void(0)" title="Bakanlık">ÇSGB</a><h5 title="Türkiye ile Kosova arasında sosyal güvenlik anlaşması imzalandı">Türkiye ile Kosova a…</h5></div><a href="/haberler/410/2/kosova" title="Haber detayı için tıklayın.">Haber Detay</a></div><div class="card"><a href="/haberler/410/3/tisk" title="Haber detayı için tıklayın."><img src="x.jpg"></a><div class="card-body"><span>1 Aralık 2026, Salı</span><a href="javascript:void(0)" title="Bakanlık">ÇSGB</a><h5 title="Bakan Işıkhan TİSK ödül törenine katıldı">Bakan Işıkhan TİSK ö…</h5></div><a href="/haberler/410/3/tisk" title="Haber detayı için tıklayın.">Haber Detay</a></div>')]);

        app(ListingPages::class)->ingest();

        $this->assertSame([
            'asgari' => ['Asgari Ücret Tespit Komisyonu ilk toplantısını yaptı', '2024-12-16'],
            'kosova' => ['Türkiye ile Kosova arasında sosyal güvenlik anlaşması imzalandı', '2026-12-02'],
            'tisk' => ['Bakan Işıkhan TİSK ödül törenine katıldı', '2026-12-01'],
        ], FeedItem::orderBy('url')->get()->mapWithKeys(fn (FeedItem $item): array => [basename($item->url) => [$item->title, $item->published_at->toDateString()]])->sortKeys()->all());
    }

    public function test_a_label_link_takes_its_title_and_date_from_the_table_around_it(): void
    {
        $this->source();
        $this->travelTo(now()->setDate(2026, 12, 10));
        Http::fake(['www.ornek.gov.tr/*' => Http::response('<a href="/haberler/410/1/kurul" style="color:black"><table><tbody><tr><td class="tablotitle">Kurumumuz ile üniversite iş birliğiyle 16 Aralık 2026 Çarşamba günü çalıştay düzenlenecek</td><td>08.12.2026</td></tr><tr><td>...</td></tr><tr><td><a href="/haberler/410/1/kurul">Detay</a></td></tr></tbody></table></a><a href="/haberler/410/2/unilever" style="color:black"><table><tbody><tr><td class="tablotitle">Unilever hakkında yürütülen soruşturma sözlü savunma toplantısı</td><td>05.12.2026</td></tr><tr><td>...</td></tr><tr><td><a href="/haberler/410/2/unilever">Detay</a></td></tr></tbody></table></a><a href="/haberler/410/3/sanayi" style="color:black"><table><tbody><tr><td class="tablotitle">Sanayi sektöründe rekabet ihlali iddiasına ilişkin karar açıklandı</td><td>01.12.2026</td></tr><tr><td>...</td></tr><tr><td><a href="/haberler/410/3/sanayi">Detay</a></td></tr></tbody></table></a>')]);

        app(ListingPages::class)->ingest();

        $this->assertSame([
            'kurul' => ['Kurumumuz ile üniversite iş birliğiyle 16 Aralık 2026 Çarşamba günü çalıştay düzenlenecek', '2026-12-08'],
            'sanayi' => ['Sanayi sektöründe rekabet ihlali iddiasına ilişkin karar açıklandı', '2026-12-01'],
            'unilever' => ['Unilever hakkında yürütülen soruşturma sözlü savunma toplantısı', '2026-12-05'],
        ], FeedItem::get()->mapWithKeys(fn (FeedItem $item): array => [basename($item->url) => [$item->title, $item->published_at->toDateString()]])->sortKeys()->all());
    }

    public function test_a_date_after_today_is_not_taken_as_the_list_date(): void
    {
        $this->source();
        $this->travelTo(now()->setDate(2026, 12, 10));
        Http::fake(['www.ornek.gov.tr/*' => Http::response('<p><a href="/haberler/410/1/tetz">TETZ buluşma programı Karadağ\'da düzenlendi 6 Haziran 2027</a></p>'
            .'<p><a href="/haberler/410/2/bakan">Bakan öğretmenlerle bir araya geldi 8 Aralık 2026</a></p>')]);

        app(ListingPages::class)->ingest();

        $this->assertSame(['bakan'], FeedItem::get()->map(fn (FeedItem $item): string => basename($item->url))->all());
    }

    public function test_a_link_without_a_listed_date_takes_the_day_its_address_names(): void
    {
        $this->source();
        $this->travelTo(now()->setDate(2026, 12, 10));
        Http::fake(['www.ornek.gov.tr/*' => Http::response('<a href="/haberler/2026/12/20261208-1.htm">Cumhurbaşkanı Kararı ile bazı atamalar yapıldı</a>')]);

        app(ListingPages::class)->ingest();

        $item = FeedItem::sole();
        $this->assertSame('2026-12-08', $item->published_at->toDateString());
        $this->assertFalse($item->date_is_estimate);
        $this->assertFalse($item->needs_details);
    }

    public function test_a_link_ending_in_a_timestamp_takes_that_day(): void
    {
        $this->source()->update(['listing_pattern' => '#^https://www\\.ornek\\.gov\\.tr/Haber/[^/?]+-\\d{14}$#']);
        $this->travelTo(now()->setDate(2026, 12, 11));
        Http::fake(['www.ornek.gov.tr/*' => Http::response('<a href="/Haber/meclis-baskani-sam-da-20261210171549">Meclis Başkanı Şam\'da Suriye Halk Meclisi Başkanı ile görüştü</a>')]);

        app(ListingPages::class)->ingest();

        $this->assertSame('2026-12-10', FeedItem::sole()->published_at->toDateString());
    }

    public function test_a_list_with_dates_skips_its_undated_links_as_menu_links(): void
    {
        $this->source();
        Http::fake(['www.ornek.gov.tr/*' => Http::response('<ul><li><a href="/haberler/410/1/haber">Bakan kongrede konuştu, 9 Aralık 2026</a></li></ul>'
            .'<nav><a href="/haberler/410/2/genelge">Hastane Yatak Sayısı ve Tanımlar Genelgesi (2008/65)</a></nav>')]);

        $this->assertSame(1, app(ListingPages::class)->ingest());

        $this->assertSame('Bakan kongrede konuştu', FeedItem::sole()->title);
    }

    public function test_undated_links_of_a_first_reading_wait_for_the_date_on_their_page(): void
    {
        $this->source();
        $listing = '<a href="/haberler/410/1/eski">İletişim Başkanı programın açılışında konuştu</a>';
        Http::fake(['www.ornek.gov.tr/*' => Http::sequence()
            ->push($listing)
            ->push($listing.'<a href="/haberler/410/2/yeni">Yeni bir haber bugün yayımlandı</a>')]);
        $this->travelTo(now()->subHour());
        app(ListingPages::class)->ingest();
        $this->travelBack();

        $this->assertSame(1, app(ListingPages::class)->ingest());

        $old = FeedItem::where('url', 'like', '%eski')->sole();
        $this->assertTrue($old->date_is_estimate);
        $this->assertTrue($old->needs_details);
        $new = FeedItem::where('url', 'like', '%yeni')->sole();
        $this->assertFalse($new->date_is_estimate);
        $this->assertFalse($new->needs_details);
        $this->assertTrue($new->published_at->greaterThan(now()->subMinute()));
    }

    public function test_migration_drops_list_page_links_so_the_lists_are_read_again(): void
    {
        $listed = $this->source();
        $feed = Source::factory()->create(['domain' => 'aa.com.tr']);
        $this->item($listed, 'https://www.ornek.gov.tr/haberler/410/1/genelge', isEstimate: true);
        $this->item($listed, 'https://www.ornek.gov.tr/haberler/410/2/yeni', isEstimate: false);
        $kept = $this->item($feed, 'https://www.aa.com.tr/gundem/haber/1', isEstimate: true);

        (require database_path('migrations/2026_12_10_190000_reread_first_listing_page_readings.php'))->up();

        $this->assertSame([$kept->id], FeedItem::pluck('id')->all());
    }

    public function test_migration_drops_iletisim_links_so_its_list_is_read_again_with_dates(): void
    {
        $iletisim = Source::factory()->create(['domain' => 'iletisim.gov.tr', 'listing_url' => 'https://www.iletisim.gov.tr/turkce/haberler']);
        $this->item($iletisim, 'https://www.iletisim.gov.tr/turkce/haberler/detay/mesaj', isEstimate: true);
        $kept = $this->item($this->source(), 'https://www.ornek.gov.tr/haberler/410/1/haber', isEstimate: false);

        (require database_path('migrations/2026_12_11_090000_reread_iletisim_listing.php'))->up();

        $this->assertSame([$kept->id], FeedItem::pluck('id')->all());
    }

    public function test_migration_dates_resmigazete_links_by_their_address(): void
    {
        $gazette = Source::factory()->create(['domain' => 'resmigazete.gov.tr', 'listing_url' => 'https://www.resmigazete.gov.tr/']);
        $item = $this->item($gazette, 'https://www.resmigazete.gov.tr/eskiler/2026/12/20261205-3.htm', isEstimate: true);
        $other = $this->item($this->source(), 'https://www.ornek.gov.tr/haberler/2026/12/20261205-3.htm', isEstimate: true);

        (require database_path('migrations/2026_12_11_110000_date_resmigazete_items_by_address.php'))->up();

        $this->assertSame('2026-12-05', $item->fresh()->published_at->toDateString());
        $this->assertFalse($item->fresh()->date_is_estimate);
        $this->assertTrue($other->fresh()->date_is_estimate);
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

    public function test_a_list_filed_by_year_is_read_from_this_years_page(): void
    {
        $this->source()->update(['listing_url' => 'https://www.ornek.gov.tr/haberler/{year}', 'listing_pattern' => '#^https://www\\.ornek\\.gov\\.tr/haberler/\\d{4}/[^/]+$#']);
        $this->travelTo(now()->setDate(2027, 1, 5));
        Http::fake(['www.ornek.gov.tr/*' => Http::response('<a href="2027/yeni-yil-duyurusu">Yeni yılda yürürlüğe giren düzenlemelere ilişkin duyuru 04.01.2027</a>')]);

        app(ListingPages::class)->ingest();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://www.ornek.gov.tr/haberler/2027');
        $this->assertSame('https://www.ornek.gov.tr/haberler/2027/yeni-yil-duyurusu', FeedItem::sole()->url);
    }

    public function test_an_empty_listing_marks_the_source_failed_instead_of_stopping_the_run(): void
    {
        $source = $this->source();
        Http::fake(['www.ornek.gov.tr/*' => Http::response('')]);

        $this->assertSame(0, app(ListingPages::class)->ingest());

        $this->assertSame(1, $source->fresh()->feed_failures);
    }

    #[DataProvider('governmentPages')]
    public function test_government_sources_take_their_news_and_skip_other_pages(string $domain, string $article, string $other): void
    {
        Source::factory()->create(['domain' => 'aa.com.tr']);
        (require database_path('migrations/2026_12_10_170000_add_government_listing_sources.php'))->up();
        (require database_path('migrations/2026_12_11_100000_add_more_government_listing_sources.php'))->up();
        (require database_path('migrations/2026_12_11_120000_add_regulator_news_sources.php'))->up();
        (require database_path('migrations/2026_12_11_130000_add_tbmm_and_tuik_news_sources.php'))->up();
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
            'justice' => ['adalet.gov.tr', 'https://www.adalet.gov.tr/cagla-tugaltay-cinayetinde-2-supheli-daha-gozaltina-alindi', 'https://www.adalet.gov.tr/haberler'],
            'labour' => ['csgb.gov.tr', 'https://www.csgb.gov.tr/haberler/asgari-ucret-tespit-komisyonu-ilk-toplantisini-yapti/', 'https://www.csgb.gov.tr/bakanlik/hakkinda/misyon-ve-vizyon/'],
            'environment' => ['csb.gov.tr', 'https://csb.gov.tr/haberler/tapuda-yeni-donem-basliyor-307645', 'https://csb.gov.tr/haberler'],
            'energy' => ['enerji.gov.tr', 'https://enerji.gov.tr/haber-detay?id=32000', 'https://enerji.gov.tr/duyuru-detay?id=30688'],
            'interior' => ['icisleri.gov.tr', 'https://www.icisleri.gov.tr/afad-gozetiminde-jandarma-personeli-eskisehirde-karli-havada-enkaz-tatbikati-yapti', 'https://www.icisleri.gov.tr/haberler-yeni'],
            'agriculture' => ['tarimorman.gov.tr', 'https://www.tarimorman.gov.tr/Haber/7444/Turkiyenin-Su-Yonetimi-Vizyonu-Bm-Su-Konferansinda-Uluslararasi-Paydaslarla-Paylasildi', 'https://www.tarimorman.gov.tr/Sayfalar/Detay.aspx?SayfaId=62'],
            'trade' => ['ticaret.gov.tr', 'https://ticaret.gov.tr/haberler/tapuda-yeni-donem-basliyor', 'https://ticaret.gov.tr/haberler'],
            'banking regulator' => ['bddk.gov.tr', 'https://www.bddk.gov.tr/Duyuru/Detay/4319', 'https://www.bddk.gov.tr/Duyuru/Liste/39'],
            'competition authority' => ['rekabet.gov.tr', 'https://www.rekabet.gov.tr/tr/Duyurular/unilever-sanayi-ve-ticaret-turk-as-basak-1b6d56969ff4f111a672005056854155', 'https://www.rekabet.gov.tr/tr/Sayfa/iletisim'],
            'capital markets board' => ['spk.gov.tr', 'https://spk.gov.tr/duyurular/basin-duyurulari/2026/basin-duyurusu_01122026', 'https://spk.gov.tr/duyurular/basin-duyurulari/2026'],
            'education' => ['meb.gov.tr', 'https://www.meb.gov.tr/bakan-tekin-tivi6-canli-yayininda-sorulari-yanitladi/haber/42777/tr', 'https://www.meb.gov.tr/basin-aciklamasi/haber/42120/tr'],
            'parliament' => ['tbmm.gov.tr', 'https://www.tbmm.gov.tr/Haber/tbmm-baskani-kurtulmus-suriye-de-20261211111457', 'https://www.tbmm.gov.tr/teskilat-semasi'],
            'statistics' => ['tuik.gov.tr', 'https://www.tuik.gov.tr/Kurumsal/Haber_Detay?id=20287', 'https://www.tuik.gov.tr/Kurumsal/Meta_Veri_Nedir'],
            'court of cassation' => ['yargitay.gov.tr', 'https://www.yargitay.gov.tr/sayfa/yargitay-baskani-sayin-omer-kerkezin-10-kasim-ataturku-anma-mesaji/2470', 'https://www.yargitay.gov.tr/sayfa/iletisim/78'],
        ];
    }

    private function item(Source $source, string $url, bool $isEstimate): FeedItem
    {
        return FeedItem::create([
            'source_id' => $source->id, 'title' => 'Bir haber başlığı', 'url' => $url, 'url_hash' => sha1($url),
            'search_text' => ' bir haber ', 'published_at' => now(), 'needs_details' => false, 'date_is_estimate' => $isEstimate,
        ]);
    }

    private function source(): Source
    {
        return Source::factory()->create([
            'name' => 'Örnek Bakanlık', 'domain' => 'ornek.gov.tr', 'feed_url' => null, 'crawl_sitemaps' => false,
            'listing_url' => 'https://www.ornek.gov.tr/haberler/', 'listing_pattern' => '#^https://www\.ornek\.gov\.tr/haberler/\d+/\d+/#',
        ]);
    }
}
