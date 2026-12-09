<x-layouts.admin title="Planlar">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Planlar ve fiyatlar</h1>
    <p class="mt-2 max-w-2xl text-sm text-white/55">
        Fiyat değişince iyzico'da yeni bir fiyat planı oluşturulur. Mevcut aboneler eski fiyattan ödemeye devam eder, yeni fiyat yeni abonelere uygulanır.
        Limit düşürülürse bu plandaki kullanıcıların fazla görevleri duraklatılır.
    </p>

    @unless ($iyzicoReady)
        <div class="glass-inset mt-4 rounded-2xl px-4 py-3 text-sm text-amber-200/90" role="note">
            iyzico anahtarları ya da <code>IYZICO_PRODUCT_REFERENCE</code> ayarlı değil. Fiyatı değişen ücretli planlar, <code>php artisan iyzico:sync-plans</code> çalıştırılana kadar satın alınamaz.
        </div>
    @endunless

    @if ($errors->any())
        <div class="glass-inset mt-4 rounded-2xl px-4 py-3 text-sm text-rose-200" role="alert">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
        @foreach ($plans as $plan)
            <form method="POST" action="{{ route('admin.plans.update', $plan) }}" class="glass-strong flex flex-col gap-4 !rounded-3xl p-5">
                @csrf @method('PATCH')
                <input type="hidden" name="plan" value="{{ $plan->id }}">
                @php($old = fn (string $key, mixed $value) => old('plan') == $plan->id ? old($key, $value) : $value)

                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-xs tracking-wide text-white/45 uppercase">{{ $plan->slug }}</p>
                        <p class="mt-1 text-xs text-white/55">{{ $plan->users_count }} kullanıcı · {{ $plan->active_subscriptions_count }} aktif abonelik</p>
                    </div>
                    @if ($plan->is_default)
                        <span class="chip">Varsayılan</span>
                    @elseif ($plan->isPurchasable())
                        <span class="chip chip-live">Satışta</span>
                    @elseif ($plan->price_monthly > 0)
                        <span class="chip chip-paused">iyzico eşleşmedi</span>
                    @endif
                </div>

                <div>
                    <label for="name-{{ $plan->id }}" class="field-label">Ad</label>
                    <input id="name-{{ $plan->id }}" name="name" value="{{ $old('name', $plan->name) }}" required maxlength="50" class="input !py-2.5">
                </div>

                <div>
                    <label for="price-{{ $plan->id }}" class="field-label">Aylık fiyat (₺)</label>
                    <input id="price-{{ $plan->id }}" name="price" type="number" min="0" step="0.01" inputmode="decimal"
                           value="{{ $old('price', $plan->price_monthly / 100) }}" required @readonly($plan->is_default) class="input !py-2.5">
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="max-{{ $plan->id }}" class="field-label">Görev limiti</label>
                        <input id="max-{{ $plan->id }}" name="max_trackers" type="number" min="1" max="1000" value="{{ $old('max_trackers', $plan->max_trackers) }}" required class="input !py-2.5">
                    </div>
                    <div>
                        <label for="members-{{ $plan->id }}" class="field-label">Takım koltuğu</label>
                        <input id="members-{{ $plan->id }}" name="max_members" type="number" min="1" max="500" value="{{ $old('max_members', $plan->max_members) }}" required class="input !py-2.5" aria-describedby="members-help-{{ $plan->id }}">
                        <p id="members-help-{{ $plan->id }}" class="mt-1 text-[11px] text-white/45">Sahip dahil. 1 = takım yok.</p>
                    </div>
                    <div>
                        <label for="interval-{{ $plan->id }}" class="field-label">En sık tarama</label>
                        <select id="interval-{{ $plan->id }}" name="min_interval_hours" class="input !py-2.5">
                            @foreach ($intervals as $interval)
                                <option value="{{ $interval->value }}" @selected($old('min_interval_hours', $plan->min_interval_hours) == $interval->value)>{{ $interval->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label for="features-{{ $plan->id }}" class="field-label">Kart özellikleri (her satıra bir tane)</label>
                    <textarea id="features-{{ $plan->id }}" name="features" rows="4" maxlength="1000" class="input !py-2.5">{{ $old('features', implode("
", $plan->features ?? [])) }}</textarea>
                    <p class="mt-1 text-xs text-white/45">Görev limiti, tarama sıklığı ve tarihli arama satırları otomatik eklenir.</p>
                </div>

                <label class="flex items-center gap-2 text-sm text-white/75">
                    <input type="checkbox" name="has_archive_search" value="1" @checked($old('has_archive_search', $plan->has_archive_search))>
                    Geçmiş tarihli arama
                </label>

                <button class="btn-primary mt-auto">Kaydet</button>
            </form>
        @endforeach
    </div>

</x-layouts.admin>
