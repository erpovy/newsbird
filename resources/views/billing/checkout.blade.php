<x-layouts.app :title="$plan->name.' abonelik'">
    <a href="{{ route('plans.index') }}" class="text-sm text-white/55 hover:text-white">← Planlar</a>

    <div class="mt-4 grid gap-6 lg:grid-cols-12">
        <section class="glass-strong p-6 sm:p-8 lg:col-span-7" aria-labelledby="billing-heading">
            <h1 id="billing-heading" class="text-2xl font-semibold tracking-tight text-white">Fatura bilgileri</h1>
            <p class="mt-1 text-sm text-white/55">iyzico abonelik ödemesi için gereklidir. Kart bilgileriniz bir sonraki adımda doğrudan iyzico'ya girilir; bizde saklanmaz.</p>

            <form method="POST" action="{{ route('billing.start', $plan) }}" class="mt-7 grid gap-5 sm:grid-cols-2">
                @csrf
                @php
                    [$first, $last] = array_pad(explode(' ', $user->name, 2), 2, '');
                    $fields = [
                        ['name', 'Ad', 'text', $first, 'given-name', ''],
                        ['surname', 'Soyad', 'text', $last, 'family-name', ''],
                        ['identity_number', 'T.C. kimlik no', 'text', '', 'off', 'inputmode="numeric" maxlength="11"'],
                        ['gsm_number', 'Cep telefonu', 'tel', '', 'tel', 'placeholder="5XX XXX XX XX"'],
                        ['city', 'Şehir', 'text', '', 'address-level1', ''],
                    ];
                @endphp
                @foreach ($fields as [$field, $label, $type, $default, $autocomplete, $extra])
                    <div>
                        <label for="{{ $field }}" class="field-label">{{ $label }}</label>
                        <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field, $default) }}" required autocomplete="{{ $autocomplete }}" class="input" {!! $extra !!}>
                        @error($field)<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div class="sm:col-span-2">
                    <label for="address" class="field-label">Fatura adresi</label>
                    <textarea id="address" name="address" rows="2" required autocomplete="street-address" class="input">{{ old('address') }}</textarea>
                    @error('address')<p class="field-error">{{ $message }}</p>@enderror
                </div>
                <button type="submit" class="btn-primary !py-3 sm:col-span-2">Ödeme adımına geç</button>
            </form>
        </section>

        <aside class="lg:col-span-5">
            <div class="glass p-6 sm:p-8">
                <p class="text-xs font-semibold tracking-wide text-white/50 uppercase">Seçilen plan</p>
                <p class="mt-2 text-2xl font-semibold text-white">{{ $plan->name }}</p>
                <p class="mt-1 text-white/70"><span class="text-3xl font-semibold text-white">{{ $plan->formattedPrice() }}</span> / ay</p>
                <ul class="mt-6 space-y-2 text-sm text-white/70">
                    <li>✦ {{ $plan->max_trackers }} arama görevi</li>
                    <li>✦ {{ $plan->min_interval_hours }} saatte bire kadar tarama</li>
                    <li>✦ Her ay otomatik yenilenir, istediğiniz zaman iptal edebilirsiniz</li>
                </ul>
                <p class="mt-6 flex items-center gap-2 text-xs text-white/45">🔒 Ödemeler iyzico güvencesiyle alınır.</p>
            </div>
        </aside>
    </div>
</x-layouts.app>
