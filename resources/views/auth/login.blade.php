<x-layouts.guest title="Giriş yap" heading="Tekrar hoş geldiniz" subheading="Takip ettiğiniz haberler sizi bekliyor.">
    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf
        <div>
            <label for="email" class="field-label">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email" class="input" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
            @error('email')<p id="email-error" class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <div class="flex items-center justify-between">
                <label for="password" class="field-label">Şifre</label>
                <a href="{{ route('password.request') }}" class="mb-1.5 text-xs text-cyan-200/80 hover:text-cyan-100">Şifremi unuttum</a>
            </div>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="input">
            @error('password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <label class="flex items-center gap-3 text-sm text-white/70">
            <input type="checkbox" name="remember" class="switch" @checked(old('remember'))>
            Beni hatırla
        </label>
        <button type="submit" class="btn-primary w-full !py-3">Giriş yap</button>
    </form>
    <x-slot:footer>Hesabınız yok mu? <a href="{{ route('register') }}" class="font-semibold text-white hover:underline">Ücretsiz başlayın</a></x-slot:footer>
</x-layouts.guest>
