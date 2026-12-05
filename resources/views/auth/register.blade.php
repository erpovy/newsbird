<x-layouts.guest title="Kayıt ol" heading="Ücretsiz hesap oluşturun" subheading="Kredi kartı gerekmez. Dakikalar içinde ilk takibinizi başlatın.">
    <form method="POST" action="{{ route('register') }}" class="space-y-5">
        @csrf
        <div>
            <label for="name" class="field-label">Ad soyad</label>
            <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus autocomplete="name" class="input">
            @error('name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="email" class="field-label">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="input">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password" class="field-label">Şifre</label>
            <input id="password" name="password" type="password" required autocomplete="new-password" class="input">
            @error('password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password_confirmation" class="field-label">Şifre (tekrar)</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
        </div>
        <button type="submit" class="btn-primary w-full !py-3">Hesap oluştur</button>
    </form>
    <x-slot:footer>Zaten hesabınız var mı? <a href="{{ route('login') }}" class="font-semibold text-white hover:underline">Giriş yapın</a></x-slot:footer>
</x-layouts.guest>
