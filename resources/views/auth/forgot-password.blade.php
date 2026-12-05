<x-layouts.guest title="Şifre sıfırlama" heading="Şifrenizi mi unuttunuz?" subheading="E-posta adresinizi girin, size sıfırlama bağlantısı gönderelim.">
    <form method="POST" action="{{ route('password.email') }}" class="space-y-5">
        @csrf
        <div>
            <label for="email" class="field-label">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email" class="input">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="btn-primary w-full !py-3">Bağlantı gönder</button>
    </form>
    <x-slot:footer><a href="{{ route('login') }}" class="font-semibold text-white hover:underline">← Girişe dön</a></x-slot:footer>
</x-layouts.guest>
