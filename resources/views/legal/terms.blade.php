<x-layouts.legal title="Kullanım Şartları">
    <p>
        Bu şartlar, {{ config('legal.company') }} ("biz") tarafından sunulan {{ config('app.name') }} hizmetinin kullanımını düzenler.
        Hesap oluşturarak bu şartları kabul etmiş olursunuz.
    </p>

    <h2>1. Hizmet</h2>
    <p>
        {{ config('app.name') }}, belirlediğiniz kelime ve ifadeleri haber kaynaklarında belirli aralıklarla tarar ve bulunan haberleri size bildirir.
        Haberlerin içeriği ilgili yayın kuruluşlarına aittir; doğruluğundan, eksiksizliğinden veya kesintisiz erişilebilirliğinden sorumlu değiliz.
        AI ile üretilen günlük özetler yalnızca haber başlıklarına dayanır ve hata içerebilir.
    </p>

    <h2>2. Hesap</h2>
    <ul>
        <li>Kayıt sırasında doğru bilgi vermeniz ve şifrenizi gizli tutmanız gerekir.</li>
        <li>Hesabınız üzerinden yapılan işlemlerden siz sorumlusunuz.</li>
        <li>Hesabınızı istediğiniz zaman Ayarlar sayfasından silebilirsiniz.</li>
    </ul>

    <h2>3. Kabul edilebilir kullanım</h2>
    <p>
        Hizmeti hukuka aykırı amaçlarla, otomatik araçlarla aşırı yük oluşturacak şekilde veya başkalarının haklarını ihlal edecek biçimde kullanamazsınız.
        Bu kurallara aykırılık hâlinde hesabınızı askıya alabilir veya kapatabiliriz.
    </p>

    <h2>4. Ücretli planlar</h2>
    <ul>
        <li>Ücretli planlar aylık olarak yenilenir ve ödeme iyzico aracılığıyla otomatik alınır.</li>
        <li>Aboneliğinizi istediğiniz zaman iptal edebilirsiniz; iptal, mevcut dönemin sonunda geçerli olur ve o döneme kadar plan özellikleri açık kalır.</li>
        <li>Ödeme alınamazsa hesabınız ücretsiz plana geçirilebilir.</li>
        <li>Fiyat değişiklikleri, yürürlüğe girmeden önce e-posta ile bildirilir.</li>
    </ul>

    <h2>5. Sorumluluğun sınırlandırılması</h2>
    <p>
        Hizmet "olduğu gibi" sunulur. Bir haberin kaçırılması, geç bildirilmesi veya kaynaklardan kaynaklanan kesintiler nedeniyle oluşabilecek
        dolaylı zararlardan, yürürlükteki mevzuatın izin verdiği ölçüde sorumlu değiliz.
    </p>

    <h2>6. Kişisel veriler</h2>
    <p>Kişisel verilerinizin nasıl işlendiği <a href="{{ route('legal.privacy') }}">KVKK Aydınlatma Metni</a>'nde açıklanmıştır.</p>

    <h2>7. Değişiklikler ve uygulanacak hukuk</h2>
    <p>
        Bu şartları güncelleyebiliriz; önemli değişiklikleri e-posta ile bildiririz. Bu şartlara Türkiye Cumhuriyeti hukuku uygulanır.
        Tüketici işlemlerinde Tüketici Hakem Heyetleri ve Tüketici Mahkemeleri yetkilidir.
    </p>

    <h2>8. İletişim</h2>
    <p>{{ config('legal.company') }} · {{ config('legal.address') }} · <a href="mailto:{{ config('legal.email') }}">{{ config('legal.email') }}</a></p>
</x-layouts.legal>
