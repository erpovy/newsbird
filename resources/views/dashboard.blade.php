<x-layouts.app title="Panel">
    @php
        $atLimit = $trackers->count() >= $plan->max_trackers;
        $defaultInterval = old('interval_hours', $allowedIntervals[0]->value ?? 12);
    @endphp

    <section class="mb-8 flex flex-col gap-2 sm:flex-row sm:items-end sm:justify-between" aria-labelledby="page-heading">
        <div>
            <p class="text-sm text-white/55">Merhaba {{ str(auth()->user()->name)->before(' ') }},</p>
            <h1 id="page-heading" class="mt-1 text-3xl font-semibold tracking-tight text-white sm:text-4xl">
                Haber <span class="font-display font-normal italic text-gradient">radarınız</span>
            </h1>
        </div>
        <p class="text-sm text-white/55">{{ $trackers->count() }} / {{ $plan->max_trackers }} görev · {{ $plan->name }} plan</p>
    </section>

    <div class="grid gap-6 lg:grid-cols-12">
        {{-- New tracker --}}
        <section class="glass-strong p-6 sm:p-7 lg:col-span-5 lg:row-span-2" aria-labelledby="new-tracker-heading">
            <h2 id="new-tracker-heading" class="text-lg font-semibold text-white">Yeni arama görevi</h2>
            <p class="mt-1 text-sm text-white/55">Kelime veya cümle girin; güvenilir kaynakları sizin için tarayalım.</p>

            @if ($atLimit)
                <div class="glass-inset mt-6 p-5 text-sm text-white/75">
                    <p class="font-semibold text-white">Görev limitinize ulaştınız.</p>
                    <p class="mt-1">{{ $plan->name }} planında en fazla {{ $plan->max_trackers }} görev oluşturabilirsiniz.</p>
                    <a href="{{ route('plans.index') }}" class="btn-primary btn-sm mt-4">Planı yükselt</a>
                </div>
            @else
                <form method="POST" action="{{ route('trackers.store') }}" class="mt-6 space-y-5">
                    @csrf
                    <div>
                        <label for="query" class="field-label">Aranacak ifade</label>
                        <input id="query" name="query" type="text" value="{{ old('query') }}" required minlength="2" maxlength="200"
                               placeholder='ör. merkez bankası faiz veya "yapay zeka yasası"' class="input" aria-describedby="query-help">
                        <p id="query-help" class="mt-1.5 text-xs text-white/45">Tam ifade için tırnak kullanın. Tüm kelimeler haberde geçmelidir.</p>
                        @error('query')<p class="field-error">{{ $message }}</p>@enderror
                    </div>

                    @include('partials.interval-picker', ['selected' => $defaultInterval])

                    <label class="glass-inset flex items-center justify-between gap-4 px-4 py-3.5">
                        <span>
                            <span class="block text-sm font-medium text-white">E-posta bildirimi</span>
                            <span class="block text-xs text-white/50">Yeni haber bulunduğunda {{ auth()->user()->email }}</span>
                        </span>
                        <input type="hidden" name="email_notifications" value="0">
                        <input type="checkbox" name="email_notifications" value="1" class="switch" @checked(old('email_notifications', true))>
                    </label>

                    <button type="submit" class="btn-primary w-full !py-3">Takibi başlat</button>
                </form>
            @endif
        </section>

        {{-- Stats --}}
        <section class="grid grid-cols-3 gap-3 lg:col-span-7" aria-label="Özet">
            @foreach ([['Aktif görev', $stats['active'], 'from-violet-400/30'], ['Bugün bulunan', $stats['today'], 'from-cyan-400/30'], ['Toplam haber', $stats['total'], 'from-pink-400/25']] as [$label, $value, $tint])
                <div class="glass relative overflow-hidden !rounded-3xl p-4 sm:p-5">
                    <div class="absolute -top-10 -right-10 size-28 rounded-full bg-gradient-to-br {{ $tint }} to-transparent blur-2xl" aria-hidden="true"></div>
                    <p class="text-[11px] font-semibold tracking-wide text-white/55 uppercase">{{ $label }}</p>
                    <p class="mt-2 text-3xl font-semibold tracking-tight text-white tabular-nums sm:text-4xl">{{ number_format($value, 0, ',', '.') }}</p>
                </div>
            @endforeach
        </section>

        {{-- Trackers --}}
        <section class="glass p-3 sm:p-4 lg:col-span-7" aria-labelledby="trackers-heading">
            <h2 id="trackers-heading" class="px-3 pt-2 pb-3 text-sm font-semibold text-white/80">Arama görevleriniz</h2>

            @forelse ($trackers as $tracker)
                <article class="group rounded-2xl px-3 py-3.5 transition hover:bg-white/[0.05] sm:px-4">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                        <a href="{{ route('trackers.show', $tracker) }}" class="min-w-0 flex-1 truncate text-[15px] font-semibold text-white hover:text-cyan-100">
                            {{ $tracker->query }}
                        </a>
                        @if ($tracker->is_active)
                            <span class="chip chip-live"><span class="dot-live" aria-hidden="true"></span>Aktif</span>
                        @else
                            <span class="chip chip-paused">Duraklatıldı</span>
                        @endif
                        <span class="chip">{{ $tracker->interval_hours->label() }}</span>
                    </div>
                    <div class="mt-2.5 flex flex-wrap items-center gap-x-4 gap-y-2 text-xs text-white/50">
                        <span><strong class="font-semibold text-white/80 tabular-nums">{{ $tracker->articles_count }}</strong> haber</span>
                        <span>Son tarama: {{ $tracker->last_run_at?->diffForHumans() ?? 'sırada' }}</span>
                        <span>{{ $tracker->email_notifications ? 'E-posta açık' : 'E-posta kapalı' }}</span>
                        <span class="ml-auto flex gap-1.5">
                            <form method="POST" action="{{ route('trackers.update', $tracker) }}">
                                @csrf @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $tracker->is_active ? 0 : 1 }}">
                                <button type="submit" class="btn-glass btn-sm">{{ $tracker->is_active ? 'Duraklat' : 'Devam et' }}</button>
                            </form>
                            <a href="{{ route('trackers.show', $tracker) }}" class="btn-glass btn-sm">Haberler</a>
                            <form method="POST" action="{{ route('trackers.destroy', $tracker) }}" onsubmit="return confirm(@js('“'.$tracker->query.'” görevi ve kayıtlı tüm haberleri kalıcı olarak silinecek. Bu işlem geri alınamaz. Devam edilsin mi?'))">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn-danger btn-sm" aria-label="“{{ $tracker->query }}” görevini sil">Sil</button>
                            </form>
                        </span>
                    </div>
                </article>
            @empty
                <div class="px-4 py-12 text-center">
                    <p class="font-display text-2xl text-white/80 italic">Radar henüz sessiz.</p>
                    <p class="mt-2 text-sm text-white/50">İlk arama görevinizi soldaki formdan oluşturun.</p>
                </div>
            @endforelse
        </section>

        {{-- Recent findings --}}
        <section class="glass p-3 sm:p-4 lg:col-span-12" aria-labelledby="recent-heading">
            <div class="flex items-center justify-between px-3 pt-2 pb-2">
                <h2 id="recent-heading" class="text-sm font-semibold text-white/80">Son bulunan haberler</h2>
                <a href="{{ route('articles.index') }}" class="text-xs font-semibold text-cyan-200/80 hover:text-cyan-100">Tüm geçmiş →</a>
            </div>
            @if ($recentArticles->isEmpty())
                <p class="px-4 py-8 text-center text-sm text-white/50">Bulunan haberler burada listelenecek.</p>
            @else
                <ul class="grid gap-x-4 md:grid-cols-2">
                    @foreach ($recentArticles as $article)
                        @include('partials.article-row', ['showTracker' => true])
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-layouts.app>
