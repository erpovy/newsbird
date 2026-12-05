<x-layouts.guest title="Yeni şifre" heading="Yeni şifre belirleyin">
    <form method="POST" action="{{ route('password.update') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <div>
            <label for="email" class="field-label">E-posta</label>
            <input id="email" name="email" type="email" value="{{ old('email', $request->email) }}" required autocomplete="email" class="input">
            @error('email')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password" class="field-label">Yeni şifre</label>
            <input id="password" name="password" type="password" required autofocus autocomplete="new-password" class="input">
            @error('password')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="password_confirmation" class="field-label">Yeni şifre (tekrar)</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input">
        </div>
        <button type="submit" class="btn-primary w-full !py-3">Şifreyi güncelle</button>
    </form>
</x-layouts.guest>
