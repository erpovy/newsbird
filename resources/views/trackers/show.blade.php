<x-layouts.app :title="$tracker->query">
    <a href="{{ route('dashboard') }}" class="text-sm text-white/55 hover:text-white">← Panel</a>

    <div class="mt-4 grid gap-6 lg:grid-cols-12">
        <section class="lg:col-span-8" aria-labelledby="page-heading">
            <div class="flex flex-wrap items-center gap-3">
                <h1 id="page-heading" class="text-3xl font-semibold tracking-tight text-white">“{{ $tracker->query }}”</h1>
                @if ($tracker->is_active)
                    <span class="chip chip-live"><span class="dot-live" aria-hidden="true"></span>Aktif</span>
                @else
                    <span class="chip chip-paused">Duraklatıldı</span>
                @endif
            </div>
            <p class="mt-2 text-sm text-white/55">
                {{ $tracker->interval_hours->label() }} taranıyor · Son tarama {{ $tracker->last_run_at?->diffForHumans() ?? 'henüz yapılmadı' }}
                @if ($tracker->is_active && $tracker->next_run_at) · Sonraki {{ $tracker->next_run_at->diffForHumans() }} @endif
            </p>

            @if ($showBrief)
                <section class="glass-strong mt-6 !rounded-3xl p-5" aria-labelledby="brief-heading">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 id="brief-heading" class="text-sm font-semibold text-white">Günlük özet</h2>
                        <span class="text-xs text-white/45">{{ $tracker->daily_brief_at->diffForHumans() }} · yapay zekâ ile oluşturuldu</span>
                    </div>
                    <p class="mt-3 text-sm leading-relaxed whitespace-pre-line text-white/80">{{ $tracker->daily_brief }}</p>
                </section>
            @endif

            <div class="glass mt-6 p-3 sm:p-4">
                <form method="GET" class="flex gap-2 px-1 pb-3" role="search">
                    <label for="q" class="sr-only">Bu görevin haberlerinde ara</label>
                    <input id="q" name="q" type="search" value="{{ $search }}" placeholder="Başlıklarda ara…" class="input !py-2.5">
                    <button type="submit" class="btn-glass">Ara</button>
                </form>
                @if ($articles->isEmpty())
                    <p class="px-4 py-12 text-center text-sm text-white/50">
                        {{ $search !== '' ? 'Aramanızla eşleşen haber yok.' : 'Henüz haber bulunmadı. İlk tarama tamamlandığında burada görünecek.' }}
                    </p>
                @else
                    <ul>
                        @foreach ($articles as $article)
                            @include('partials.article-row')
                        @endforeach
                    </ul>
                @endif
            </div>
            {{ $articles->links() }}

            <section class="glass mt-6 flex flex-wrap items-center justify-between gap-3 p-5" aria-labelledby="archive-heading">
                <div>
                    <h2 id="archive-heading" class="text-sm font-semibold text-white">Belirli bir tarih aralığında haber arıyorsanız</h2>
                    <p class="mt-1 text-xs text-white/55">Bu görev son 7 günün haberleriyle başlar, sonra yeni çıkanları ekler. Geçmiş tarihli haberler için tarihli aramayı kullanın.</p>
                </div>
                @if ($canSearchArchive)
                    <a href="{{ route('articles.archive', ['prefill' => $tracker->query]) }}" class="btn-glass">Tarihli arama</a>
                @else
                    <a href="{{ route('plans.index') }}" class="btn-primary">Premium hesaba geçin</a>
                @endif
            </section>
        </section>

        <aside class="space-y-6 lg:col-span-4" aria-label="Görev ayarları">
            <section class="glass-strong p-6">
                <h2 class="text-sm font-semibold text-white">Görev ayarları</h2>
                <form method="POST" action="{{ route('trackers.update', $tracker) }}" class="mt-5 space-y-5">
                    @csrf @method('PATCH')
                    <div>
                        <label for="query" class="field-label">Aranacak ifade</label>
                        <input id="query" name="query" type="text" value="{{ old('query', $tracker->query) }}" required minlength="2" maxlength="200" class="input" aria-describedby="query-help">
                        <p id="query-help" class="mt-1.5 text-xs text-white/45">Tam ifade için tırnak kullanın. Tüm kelimeler haberde geçmelidir.</p>
                        @error('query')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    @include('partials.interval-picker', ['selected' => old('interval_hours', $tracker->interval_hours->value)])
                    <label class="flex items-center justify-between gap-4 text-sm text-white/80">
                        E-posta bildirimi
                        <input type="hidden" name="email_notifications" value="0">
                        <input type="checkbox" name="email_notifications" value="1" class="switch" @checked(old('email_notifications', $tracker->email_notifications))>
                    </label>
                    <label class="flex items-center justify-between gap-4 text-sm text-white/80">
                        Görev aktif
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1" class="switch" @checked(old('is_active', $tracker->is_active))>
                    </label>
                    <button type="submit" class="btn-primary w-full">Kaydet</button>
                </form>
            </section>

            <section class="glass p-6">
                <h2 class="text-sm font-semibold text-white">Görevi sil</h2>
                <p class="mt-1 text-xs text-white/55">Görev ve kayıtlı tüm haberleri kalıcı olarak silinir. Bu işlem geri alınamaz.</p>
                <form method="POST" action="{{ route('trackers.destroy', $tracker) }}" class="mt-4" onsubmit="return confirm(@js('“'.$tracker->query.'” görevi ve kayıtlı tüm haberleri kalıcı olarak silinecek. Bu işlem geri alınamaz. Devam edilsin mi?'))">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn-danger w-full">Görevi sil</button>
                </form>
            </section>
        </aside>
    </div>
</x-layouts.app>
