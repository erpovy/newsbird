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

    @include('partials.two-factor-settings')

    @unless ($user->is_admin)
        <section class="glass mt-6 p-6 sm:p-7" aria-labelledby="delete-heading">
            <h2 id="delete-heading" class="text-lg font-semibold text-white">Hesabı sil</h2>
            <p class="mt-1 text-sm text-white/55">
                Hesabınız, takipleriniz, haber geçmişiniz ve arşiv aramalarınız kalıcı olarak silinir. Aktif aboneliğiniz varsa önce iptal edilir.
                @if ($user->ownedTeam)
                    Takımınız ve takımın ortak takipleri de silinir; üyeler kendi hesaplarına döner.
                @endif
                Bu işlem geri alınamaz. Ayrıntılar için <a href="{{ route('legal.privacy') }}" class="font-semibold text-white hover:underline">KVKK Aydınlatma Metni</a>.
            </p>
            <form method="POST" action="{{ route('account.destroy') }}" class="mt-6 flex flex-col gap-4 sm:flex-row sm:items-end"
                  onsubmit="return confirm('Hesabınız ve tüm verileriniz kalıcı olarak silinecek. Emin misiniz?')">
                @csrf @method('DELETE')
                <div class="flex-1">
                    <label for="delete_password" class="field-label">Onaylamak için şifreniz</label>
                    <input id="delete_password" name="password" type="password" required autocomplete="current-password" class="input">
                    @error('password', 'deleteAccount')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="btn-danger">Hesabımı kalıcı olarak sil</button>
            </form>
        </section>
    @endunless
</x-layouts.app>
