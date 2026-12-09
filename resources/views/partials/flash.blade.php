@php
    $messages = [
        'profile-information-updated' => 'Profil bilgileriniz güncellendi.',
        'password-updated' => 'Şifreniz güncellendi.',
        'verification-link-sent' => 'Yeni doğrulama bağlantısı e-posta adresinize gönderildi.',
        'two-factor-authentication-enabled' => 'QR kodu doğrulama uygulamanızla tarayıp kodu girin.',
        'two-factor-authentication-confirmed' => 'İki adımlı doğrulama açıldı.',
        'two-factor-authentication-disabled' => 'İki adımlı doğrulama kapatıldı.',
        'recovery-codes-generated' => 'Yeni kurtarma kodları oluşturuldu; eskileri artık geçersiz.',
    ];
    $status = session('status');
@endphp
@if ($status)
    <div role="status" class="glass-strong mb-6 flex items-center gap-3 !rounded-2xl px-4 py-3 text-sm text-white">
        <span class="grid size-6 shrink-0 place-items-center rounded-full bg-emerald-400/20 text-emerald-300" aria-hidden="true">✓</span>
        {{ $messages[$status] ?? $status }}
    </div>
@endif
@error('payment')
    <div role="alert" class="glass-strong mb-6 flex items-center gap-3 !rounded-2xl px-4 py-3 text-sm text-rose-100">
        <span class="grid size-6 shrink-0 place-items-center rounded-full bg-rose-400/20 text-rose-300" aria-hidden="true">!</span>
        {{ $message }}
    </div>
@enderror
