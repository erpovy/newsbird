<x-layouts.guest title="E-posta doğrulama" heading="E-postanızı doğrulayın" subheading="Haber bildirimlerini doğru adrese gönderebilmemiz için e-postanıza gelen bağlantıya tıklayın.">
    <div class="flex flex-col gap-3 sm:flex-row">
        <form method="POST" action="{{ route('verification.send') }}" class="flex-1">
            @csrf
            <button type="submit" class="btn-primary w-full">Bağlantıyı tekrar gönder</button>
        </form>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="btn-glass w-full">Çıkış yap</button>
        </form>
    </div>
</x-layouts.guest>
