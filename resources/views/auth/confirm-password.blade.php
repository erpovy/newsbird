<x-layouts.guest title="Şifre onayı" heading="Şifrenizi onaylayın" subheading="Bu güvenlik ayarını değiştirmeden önce şifrenizi tekrar girin.">
    <form method="POST" action="{{ route('password.confirm.store') }}" class="space-y-5">
        @csrf
        <div>
            <label for="password" class="field-label">Şifre</label>
            <input id="password" name="password" type="password" required autofocus autocomplete="current-password" class="input">
            @error('password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="btn-primary w-full !py-3">Onayla</button>
    </form>
    <x-slot:footer><a href="{{ route('settings') }}" class="font-semibold text-white hover:underline">← Ayarlara dön</a></x-slot:footer>
</x-layouts.guest>
