<x-layouts.legal title="KVKK Aydınlatma Metni ve Gizlilik Politikası">
    <p>
        Bu metin, 6698 sayılı Kişisel Verilerin Korunması Kanunu ("KVKK") madde 10 uyarınca, {{ config('app.name') }} hizmetini
        kullanırken işlenen kişisel verileriniz hakkında sizi bilgilendirmek için hazırlanmıştır.
    </p>

    <h2>1. Veri sorumlusu</h2>
    <p>
        {{ config('legal.company') }}<br>
        {{ config('legal.address') }}<br>
        E-posta: <a href="mailto:{{ config('legal.email') }}">{{ config('legal.email') }}</a>
    </p>

    <h2>2. İşlenen kişisel veriler</h2>
    <ul>
        <li><strong>Kimlik ve iletişim:</strong> ad soyad, e-posta adresi.</li>
        <li><strong>Hesap güvenliği:</strong> şifrenizin geri döndürülemez özeti (şifrenin kendisi saklanmaz), oturum kayıtları, IP adresi ve tarayıcı bilgisi.</li>
        <li><strong>Hizmet kullanımı:</strong> oluşturduğunuz takip sorguları, bildirim tercihleri, bulunan haber kayıtları ve arşiv aramalarınız.</li>
        <li><strong>Abonelik:</strong> plan bilgisi ve ödeme kuruluşunun verdiği abonelik referansı. Kart bilgileriniz bizim sunucularımızda <strong>saklanmaz</strong>; doğrudan iyzico tarafından işlenir.</li>
    </ul>

    <h2>3. İşleme amaçları ve hukuki sebepler</h2>
    <ul>
        <li>Hesabınızı oluşturmak, takiplerinizi çalıştırmak ve yeni haberleri e-postayla iletmek: sözleşmenin kurulması ve ifası (KVKK md. 5/2-c).</li>
        <li>Abonelik ücretlerinin tahsili ve faturalandırma: sözleşmenin ifası ve hukuki yükümlülük (md. 5/2-c, 5/2-ç).</li>
        <li>Hesap güvenliği, kötüye kullanımın önlenmesi ve hizmetin iyileştirilmesi: meşru menfaat (md. 5/2-f).</li>
        <li>Yetkili kurumların talepleri: hukuki yükümlülük (md. 5/2-ç).</li>
    </ul>

    <h2>4. Aktarılan taraflar</h2>
    <ul>
        <li><strong>iyzico Ödeme Hizmetleri A.Ş.:</strong> abonelik ödemelerinin alınması.</li>
        <li><strong>Barındırma ve e-posta hizmet sağlayıcıları:</strong> verilerin saklanması ve bildirim e-postalarının gönderilmesi.</li>
        <li><strong>Google (Google News ve Gemini API):</strong> haber aramak için takip sorgunuz, günlük AI özeti için takip sorgunuz ve haber başlıkları gönderilir. Bu aktarımda adınız veya e-posta adresiniz <strong>gönderilmez</strong>. Bu hizmetlerin sunucuları yurt dışında bulunabilir (KVKK md. 9).</li>
        <li>Kanunen yetkili kamu kurum ve kuruluşları.</li>
    </ul>

    <h2>5. Toplama yöntemi</h2>
    <p>Verileriniz, kayıt ve ayarlar formları ile hizmeti kullanmanız sırasında elektronik ortamda otomatik yollarla toplanır.</p>

    <h2>6. Saklama süresi</h2>
    <p>
        Verileriniz hesabınız açık kaldığı sürece saklanır. Hesabınızı <strong>Ayarlar &gt; Hesabı sil</strong> bölümünden sildiğinizde
        takipleriniz, haber geçmişiniz, arşiv aramalarınız ve oturum kayıtlarınız derhal silinir. Mevzuat gereği saklanması zorunlu
        ödeme ve fatura kayıtları ilgili yasal süre boyunca saklanır.
    </p>

    <h2>7. Çerezler</h2>
    <p>Yalnızca oturumunuzu açık tutmak ve form güvenliğini (CSRF) sağlamak için zorunlu çerezler kullanılır. Reklam veya izleme çerezi kullanılmaz.</p>

    <h2>8. KVKK madde 11 kapsamındaki haklarınız</h2>
    <ul>
        <li>Kişisel verilerinizin işlenip işlenmediğini öğrenme ve işlenmişse bilgi talep etme,</li>
        <li>İşlenme amacını ve amacına uygun kullanılıp kullanılmadığını öğrenme,</li>
        <li>Yurt içinde veya yurt dışında aktarıldığı üçüncü kişileri bilme,</li>
        <li>Eksik veya yanlış işlenmişse düzeltilmesini isteme,</li>
        <li>KVKK md. 7 şartları çerçevesinde silinmesini veya yok edilmesini isteme,</li>
        <li>Düzeltme ve silme işlemlerinin aktarılan üçüncü kişilere bildirilmesini isteme,</li>
        <li>Otomatik sistemlerle analiz edilmesi sonucu aleyhinize bir sonuç çıkmasına itiraz etme,</li>
        <li>Kanuna aykırı işleme nedeniyle zarara uğramanız hâlinde zararın giderilmesini talep etme.</li>
    </ul>
    <p>
        Taleplerinizi <a href="mailto:{{ config('legal.email') }}">{{ config('legal.email') }}</a> adresine, kayıtlı e-posta adresinizden
        iletebilirsiniz. Talepleriniz en geç 30 gün içinde ücretsiz olarak sonuçlandırılır.
    </p>
</x-layouts.legal>
