<x-layouts.app title="Ayarlar">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Ayarlar</h1>

    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <section class="glass-strong p-6 sm:p-7" aria-labelledby="profile-heading">
            <h2 id="profile-heading" class="text-lg font-semibold text-white">Profil</h2>
            <p class="mt-1 text-sm text-white/55">Bildirimler bu e-posta adresine gönderilir. Adresi değiştirirseniz yeniden doğrulamanız gerekir.</p>
            <form method="POST" action="{{ route('user-profile-information.update') }}" class="mt-6 space-y-5">
                @csrf @method('PUT')
                <div>
                    <label for="name" class="field-label">Ad soyad</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required autocomplete="name" class="input">
                    @error('name', 'updateProfileInformation')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="email" class="field-label">E-posta</label>
                    <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required autocomplete="email" class="input">
                    @error('email', 'updateProfileInformation')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="btn-primary">Kaydet</button>
            </form>
        </section>

        <section class="glass p-6 sm:p-7" aria-labelledby="password-heading">
            <h2 id="password-heading" class="text-lg font-semibold text-white">Şifre</h2>
            <form method="POST" action="{{ route('user-password.update') }}" class="mt-6 space-y-5">
                @csrf @method('PUT')
                <div>
                    <label for="current_password" class="field-label">Mevcut şifre</label>
                    <input id="current_password" name="current_password" type="password" required autocomplete="current-password" class="input">
                    @error('current_password', 'updatePassword')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password" class="field-label">Yeni şifre</label>
                    <input id="password" name="password" type="password" required autocomplete="new-password" class="input">
                    @error('password', 'updatePassword')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="password_confirmation" class="field-label">Yeni şifre (tekrar)</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
                </div>
                <button type="submit" class="btn-glass">Şifreyi güncelle</button>
            </form>
        </section>
    </div>
</x-layouts.app>
