{{-- Expects: $user --}}
@php
    $isOn = $user->hasEnabledTwoFactorAuthentication();
    $awaitingConfirmation = filled($user->two_factor_secret) && ! $isOn;
    // Recovery codes are only shown right after they were created, not on every visit.
    $showRecoveryCodes = $isOn && in_array(session('status'), ['two-factor-authentication-confirmed', 'recovery-codes-generated'], true);
@endphp

<section class="glass mt-6 p-6 sm:p-7" aria-labelledby="two-factor-heading">
    <h2 id="two-factor-heading" class="text-lg font-semibold text-white">
        İki adımlı doğrulama
        @if ($isOn)
            <span class="chip chip-live ml-1 !py-0">Açık</span>
        @else
            <span class="chip chip-paused ml-1 !py-0">Kapalı</span>
        @endif
    </h2>
    <p class="mt-1 max-w-2xl text-sm text-white/55">
        Girişte şifrenize ek olarak Google Authenticator, Microsoft Authenticator veya 1Password gibi bir uygulamadaki 6 haneli kod istenir.
    </p>

    @if ($awaitingConfirmation)
        <div class="mt-6 flex flex-col gap-6 sm:flex-row sm:items-start">
            <div class="w-fit shrink-0 rounded-2xl bg-white p-3" aria-label="İki adımlı doğrulama QR kodu">{!! $user->twoFactorQrCodeSvg() !!}</div>
            <div class="min-w-0 flex-1 space-y-4 text-sm">
                <p class="text-white/75">QR kodu doğrulama uygulamanızla tarayın. Tarayamıyorsanız bu anahtarı elle girin:</p>
                <p class="font-mono text-white select-all break-all">{{ decrypt($user->two_factor_secret) }}</p>
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <label for="two-factor-code" class="field-label">Doğrulama kodu</label>
                        <input id="two-factor-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required class="input !w-40 font-mono tracking-[0.3em]">
                    </div>
                    <button type="submit" class="btn-primary">Onayla ve aç</button>
                </form>
                @error('code', 'confirmTwoFactorAuthentication')<p class="field-error">{{ $message }}</p>@enderror
            </div>
        </div>
    @endif

    @if ($showRecoveryCodes)
        <div class="glass-inset mt-6 rounded-2xl p-4">
            <h3 class="font-semibold text-white">Kurtarma kodları</h3>
            <p class="mt-1 text-sm text-white/60">Telefonunuzu kaybederseniz bu kodlarla giriş yapabilirsiniz; her kod bir kez kullanılır. Güvenli bir yere kaydedin, bu sayfadan çıkınca tekrar gösterilmez.</p>
            <ul class="mt-3 grid gap-1 font-mono text-sm text-white select-all sm:grid-cols-2">
                @foreach ($user->recoveryCodes() as $code)
                    <li>{{ $code }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="mt-6 flex flex-wrap gap-3">
        @if (! $isOn && ! $awaitingConfirmation)
            <form method="POST" action="{{ route('two-factor.enable') }}">
                @csrf
                <button type="submit" class="btn-primary">İki adımlı doğrulamayı aç</button>
            </form>
        @endif
        @if ($isOn)
            <form method="POST" action="{{ route('two-factor.recovery-codes') }}">
                @csrf
                <button type="submit" class="btn-glass">Yeni kurtarma kodları oluştur</button>
            </form>
        @endif
        @if ($isOn || $awaitingConfirmation)
            <form method="POST" action="{{ route('two-factor.disable') }}" onsubmit="return confirm('İki adımlı doğrulama kapatılsın mı?')">
                @csrf @method('DELETE')
                <button type="submit" class="btn-danger">{{ $isOn ? 'Kapat' : 'Vazgeç' }}</button>
            </form>
        @endif
    </div>
</section>
