<x-layouts.guest title="İki adımlı doğrulama" heading="İki adımlı doğrulama" subheading="Doğrulama uygulamanızdaki 6 haneli kodu girin.">
    <form method="POST" action="{{ route('two-factor.login.store') }}" class="space-y-5">
        @csrf
        <div>
            <label for="code" class="field-label">Doğrulama kodu</label>
            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" autofocus maxlength="6" class="input font-mono tracking-[0.3em]">
            @error('code')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="btn-primary w-full !py-3">Giriş yap</button>
    </form>

    <details class="mt-6 text-sm text-white/65">
        <summary class="cursor-pointer">Telefonunuza erişemiyor musunuz? Kurtarma kodu kullanın</summary>
        <form method="POST" action="{{ route('two-factor.login.store') }}" class="mt-4 space-y-4">
            @csrf
            <div>
                <label for="recovery_code" class="field-label">Kurtarma kodu</label>
                <input id="recovery_code" name="recovery_code" type="text" autocomplete="off" class="input font-mono">
                @error('recovery_code')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn-glass w-full">Kurtarma koduyla giriş yap</button>
        </form>
    </details>
    <x-slot:footer><a href="{{ route('login') }}" class="font-semibold text-white hover:underline">← Girişe dön</a></x-slot:footer>
</x-layouts.guest>
