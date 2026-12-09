<x-layouts.admin title="Ayarlar">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Ayarlar</h1>

    <section class="glass-strong mt-6 flex flex-wrap items-center justify-between gap-4 !rounded-3xl p-5" aria-labelledby="brief-heading">
        <div class="max-w-2xl">
            <h2 id="brief-heading" class="font-semibold text-white">
                Yapay zekâ günlük özeti
                @if ($briefSwitchedOn && $briefConfigured)
                    <span class="chip chip-live ml-1 !py-0">Açık</span>
                @else
                    <span class="chip chip-paused ml-1 !py-0">Kapalı</span>
                @endif
            </h2>
            <p class="mt-1 text-sm text-white/55">
                Her sabah 07:00'de, son 24 saatte haber bulan görevler için Gemini ({{ $briefModel }}) ile kısa bir özet yazılır ve görev sayfasında gösterilir.
                Kapatınca yeni özet üretilmez ve mevcut özetler gizlenir.
            </p>
            @unless ($briefConfigured)
                <p class="mt-2 text-sm text-amber-300">GEMINI_API_KEY tanımlı değil; anahtar eklenene kadar özellik çalışmaz.</p>
            @endunless
        </div>
        <form method="POST" action="{{ route('admin.settings.brief') }}">
            @csrf
            @method('PATCH')
            <button class="{{ $briefSwitchedOn ? 'btn-glass' : 'btn-primary' }}">{{ $briefSwitchedOn ? 'Devre dışı bırak' : 'Etkinleştir' }}</button>
        </form>
    </section>

    <section class="glass mt-6 !rounded-3xl p-5 sm:p-6" aria-labelledby="payments-heading">
        <h2 id="payments-heading" class="font-semibold text-white">Ödeme yöntemleri</h2>
        <p class="mt-1 max-w-2xl text-sm text-white/55">
            Kapattığınız yöntem Planlar sayfasında gösterilmez. Mevcut kart abonelikleri iyzico'da yenilenmeye devam eder.
        </p>

        <form method="POST" action="{{ route('admin.settings.payments') }}" class="mt-5 space-y-5">
            @csrf @method('PATCH')
            <div class="flex flex-wrap gap-6">
                @foreach ([['iyzico_enabled', 'Kredi kartı (iyzico)', $iyzicoEnabled], ['bank_transfer_enabled', 'Banka havalesi', $bankSwitchedOn]] as [$field, $label, $isOn])
                    <label class="flex items-center gap-3 text-sm text-white">
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input type="checkbox" name="{{ $field }}" value="1" class="switch" @checked(old($field, $isOn))>
                        {{ $label }}
                    </label>
                @endforeach
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="bank_name" class="field-label">Banka</label>
                    <input id="bank_name" name="bank_name" value="{{ old('bank_name', $bank['name']) }}" maxlength="100" class="input !py-2.5">
                    @error('bank_name')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="bank_account_holder" class="field-label">Hesap sahibi</label>
                    <input id="bank_account_holder" name="bank_account_holder" value="{{ old('bank_account_holder', $bank['holder']) }}" maxlength="150" class="input !py-2.5">
                    @error('bank_account_holder')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="bank_iban" class="field-label">IBAN</label>
                    <input id="bank_iban" name="bank_iban" value="{{ old('bank_iban', \App\Services\PaymentMethods::formatIban($bank['iban'])) }}" placeholder="TR00 0000 0000 0000 0000 0000 00" autocomplete="off" class="input !py-2.5 font-mono">
                    @error('bank_iban')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="bank_note" class="field-label">Müşteriye not (isteğe bağlı)</label>
                    <textarea id="bank_note" name="bank_note" rows="2" maxlength="500" class="input !py-2.5">{{ old('bank_note', $bank['note']) }}</textarea>
                    @error('bank_note')<p class="field-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <button type="submit" class="btn-primary">Kaydet</button>
        </form>
    </section>
</x-layouts.admin>
