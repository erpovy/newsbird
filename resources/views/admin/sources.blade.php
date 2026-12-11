<x-layouts.admin title="Kaynaklar">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-3xl font-semibold tracking-tight text-white">Güvenilir kaynaklar</h1>
            <p class="mt-2 max-w-2xl text-sm text-white/55">
                Kullanıcılar yalnızca bu alan adlarından gelen haberleri görür. RSS adresi olan kaynaklar doğrudan taranır;
                geçmiş arşiv sitemap'lerden dolar, sitemap boşsa robots.txt'den bulunur.
            </p>
        </div>
        <a href="#kaynak-ekle" class="btn-primary">+ Kaynak ekle</a>
    </div>

    <dl class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="glass-strong !rounded-2xl px-4 py-3">
            <dt class="text-[11px] font-semibold tracking-wide text-white/50 uppercase">Toplam</dt>
            <dd class="mt-1 text-2xl font-semibold text-white tabular-nums">{{ $counts['all'] }}</dd>
        </div>
        <div class="glass-strong !rounded-2xl px-4 py-3">
            <dt class="text-[11px] font-semibold tracking-wide text-white/50 uppercase">Aktif</dt>
            <dd class="mt-1 text-2xl font-semibold text-emerald-200 tabular-nums">{{ $counts['active'] }}</dd>
        </div>
        <div @class(['glass-strong !rounded-2xl px-4 py-3', 'border border-rose-400/30' => $counts['failing'] > 0])>
            <dt class="text-[11px] font-semibold tracking-wide text-white/50 uppercase">Feed hatası</dt>
            <dd @class(['mt-1 text-2xl font-semibold tabular-nums', 'text-rose-300' => $counts['failing'] > 0, 'text-white' => $counts['failing'] === 0])>{{ $counts['failing'] }}</dd>
        </div>
        <div class="glass-strong !rounded-2xl px-4 py-3">
            <dt class="text-[11px] font-semibold tracking-wide text-white/50 uppercase">Arşivi taranan</dt>
            <dd class="mt-1 text-2xl font-semibold text-white tabular-nums">{{ $counts['archived'] }}</dd>
        </div>
    </dl>

    @if ($errors->any())
        <div role="alert" class="glass-strong mt-4 flex flex-wrap items-center gap-3 !rounded-2xl border border-rose-400/30 px-4 py-3 text-sm text-white">
            <span class="min-w-0 flex-1">Kaynak eklenemedi: {{ $errors->first() }}</span>
            <a href="#kaynak-ekle" class="btn-glass btn-sm">Forma git</a>
        </div>
    @endif

    @if ($counts['failing'] > 0 && $filter !== 'failing')
        <div role="alert" class="glass-strong mt-4 flex flex-wrap items-center gap-3 !rounded-2xl border border-rose-400/30 px-4 py-3 text-sm text-white">
            <span class="grid size-6 shrink-0 place-items-center rounded-full bg-rose-400/20 text-rose-300" aria-hidden="true">!</span>
            <span class="min-w-0 flex-1">{{ $counts['failing'] }} kaynağın RSS feed'i hata veriyor; bu kaynaklardan yeni haber gelmiyor.</span>
            <a href="{{ route('admin.sources.index', ['filter' => 'failing']) }}" class="btn-glass btn-sm">Hatalıları göster</a>
        </div>
    @endif

    <form method="GET" action="{{ route('admin.sources.index') }}" class="glass-strong mt-6 flex flex-col gap-3 !rounded-3xl p-3 sm:flex-row sm:items-center" role="search">
        <input type="hidden" name="filter" value="{{ $filter }}">
        <label for="q" class="sr-only">Ad veya alan adı ara</label>
        <input id="q" name="q" type="search" value="{{ $search }}" placeholder="Ad veya alan adı…" class="input !py-2.5 sm:flex-1">
        <nav aria-label="Kaynak filtresi" class="flex shrink-0 gap-1 overflow-x-auto">
            @foreach (['all' => ['Tümü', $counts['all']], 'failing' => ['Hatalı', $counts['failing']], 'inactive' => ['Kapalı', $counts['inactive']]] as $value => [$label, $count])
                <a href="{{ route('admin.sources.index', array_filter(['q' => $search, 'filter' => $value === 'all' ? null : $value])) }}"
                   @if ($filter === $value) aria-current="page" @endif
                   @class(['nav-link whitespace-nowrap !py-2 text-xs', '!bg-white/12 !text-white' => $filter === $value])>
                    {{ $label }} <span class="text-white/45 tabular-nums">{{ $count }}</span>
                </a>
            @endforeach
        </nav>
        <button class="btn-glass btn-sm sm:!py-2.5">Ara</button>
    </form>

    <section aria-label="Kaynak listesi" class="glass mt-4 overflow-hidden !rounded-3xl">
        <div class="hidden grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_auto] gap-4 border-b border-white/[0.06] px-5 py-3 text-[11px] font-semibold tracking-wide text-white/45 uppercase md:grid">
            <span>Kaynak</span><span>Feed</span><span>Arşiv</span><span class="w-36 text-right">İşlemler</span>
        </div>

        <ul class="divide-y divide-white/[0.06]">
            @forelse ($sources as $source)
                @php($failing = $isFailing($source))
                @php($feedUrl = $source->feed_url ?? $source->listing_url)
                <li @class([
                    'relative grid gap-3 px-5 py-4 transition hover:bg-white/[0.03] md:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)_minmax(0,1fr)_auto] md:items-center md:gap-4',
                    'opacity-55' => ! $source->is_active,
                ])>
                    @if ($failing)
                        <span class="absolute inset-y-3 left-0 w-0.5 rounded-full bg-rose-400" aria-hidden="true"></span>
                    @endif

                    <div class="flex min-w-0 items-center gap-3">
                        <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-white/[0.07] text-sm font-semibold text-white/80" aria-hidden="true">{{ mb_strtoupper(mb_substr($source->name, 0, 1)) }}</span>
                        <div class="min-w-0">
                            <p class="flex flex-wrap items-center gap-x-2 font-medium text-white">
                                <span class="truncate">{{ $source->name }}</span>
                                @unless ($source->is_active)<span class="chip chip-paused !py-0">Kapalı</span>@endunless
                            </p>
                            <p class="truncate text-xs text-white/55">{{ $source->domain }}</p>
                            @if ($feedUrl)
                                <a href="{{ $feedUrl }}" target="_blank" rel="noopener noreferrer" class="block truncate text-[11px] text-white/35 hover:text-white/70 hover:underline" title="{{ $feedUrl }}">{{ $feedUrl }}</a>
                            @endif
                        </div>
                    </div>

                    <div class="min-w-0 text-xs">
                        <span class="mr-1 text-white/40 md:hidden">Feed:</span>
                        @if (! $feedUrl)
                            <span class="text-white/40">Feed yok</span>
                        @elseif ($failing)
                            <span class="inline-flex items-center gap-1.5 font-semibold text-rose-300"><span class="size-1.5 rounded-full bg-rose-400" aria-hidden="true"></span>{{ $source->feed_failures }} kez başarısız</span>
                            <span class="block truncate text-white/50" title="{{ $source->feed_error }}">{{ $source->feed_error }}</span>
                            <span class="block text-white/40">Son başarılı: {{ $source->feed_ok_at?->diffForHumans() ?? 'hiç' }}</span>
                        @elseif ($source->feed_ok_at)
                            <span class="inline-flex items-center gap-1.5 text-emerald-300"><span class="size-1.5 rounded-full bg-emerald-400" aria-hidden="true"></span>Çalışıyor</span>
                            <span class="block text-white/40">{{ $source->feed_ok_at->diffForHumans() }}</span>
                        @else
                            <span class="text-white/45">Henüz taranmadı</span>
                        @endif
                    </div>

                    <div class="min-w-0 text-xs">
                        <span class="mr-1 text-white/40 md:hidden">Arşiv:</span>
                        @if (! $source->crawl_sitemaps)
                            <span class="text-white/40">Taranmıyor</span>
                        @elseif ($source->sitemap_files_count === 0)
                            <span class="text-white/45">Henüz taranmadı</span>
                        @else
                            @php($percent = (int) round($source->crawled_sitemap_files_count / $source->sitemap_files_count * 100))
                            <span class="text-white/70 tabular-nums">{{ $source->crawled_sitemap_files_count }} / {{ $source->sitemap_files_count }} sitemap</span>
                            <span class="mt-1.5 block h-1 max-w-40 overflow-hidden rounded-full bg-white/10" role="progressbar" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $source->name }} arşiv taraması">
                                <span class="block h-full rounded-full bg-gradient-to-r from-aurora-violet to-aurora-cyan" style="width: {{ $percent }}%"></span>
                            </span>
                        @endif
                    </div>

                    <div class="flex gap-1.5 md:w-36 md:justify-end">
                        <form method="POST" action="{{ route('admin.sources.update', $source) }}">
                            @csrf @method('PATCH')
                            <button class="btn-glass btn-sm" aria-label="{{ $source->name }} kaynağını {{ $source->is_active ? 'kapat' : 'aç' }}">{{ $source->is_active ? 'Kapat' : 'Aç' }}</button>
                        </form>
                        <form method="POST" action="{{ route('admin.sources.destroy', $source) }}" onsubmit="return confirm(@js($source->name.' silinsin mi?'))">
                            @csrf @method('DELETE')
                            <button class="btn-danger btn-sm" aria-label="{{ $source->name }} kaynağını sil">Sil</button>
                        </form>
                    </div>
                </li>
            @empty
                <li class="px-5 py-10 text-center text-sm text-white/50">
                    Bu aramaya uyan kaynak yok.
                    <a href="{{ route('admin.sources.index') }}" class="text-white/80 underline">Filtreyi temizle</a>
                </li>
            @endforelse
        </ul>
    </section>

    <section id="kaynak-ekle" aria-labelledby="kaynak-ekle-baslik" class="glass-strong mt-6 scroll-mt-28 !rounded-3xl p-5">
        <h2 id="kaynak-ekle-baslik" class="text-lg font-semibold text-white">Yeni kaynak ekle</h2>
        <p class="mt-1 text-xs text-white/50">Alan adı "www." olmadan kaydedilir; alt alan adları da kapsanır.</p>

        <form method="POST" action="{{ route('admin.sources.store') }}" class="mt-4 grid gap-4 sm:grid-cols-2">
            @csrf
            <div>
                <label for="name" class="field-label">Ad</label>
                <input id="name" name="name" value="{{ old('name') }}" placeholder="Örnek Haber" required maxlength="100" class="input !py-2.5">
                @error('name')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="domain" class="field-label">Alan adı</label>
                <input id="domain" name="domain" value="{{ old('domain') }}" placeholder="ornek.com" required maxlength="150" class="input !py-2.5">
                @error('domain')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="feed_url" class="field-label">RSS adresi <span class="normal-case text-white/35">(isteğe bağlı)</span></label>
                <input id="feed_url" name="feed_url" type="url" value="{{ old('feed_url') }}" placeholder="https://ornek.com/rss" class="input !py-2.5">
                @error('feed_url')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="sitemap_url" class="field-label">Sitemap adresi <span class="normal-case text-white/35">(isteğe bağlı)</span></label>
                <input id="sitemap_url" name="sitemap_url" type="url" value="{{ old('sitemap_url') }}" placeholder="https://ornek.com/sitemap.xml" class="input !py-2.5">
                @error('sitemap_url')<p class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="sm:col-span-2 sm:flex sm:justify-end">
                <button type="submit" class="btn-primary w-full sm:w-auto">Kaynağı ekle</button>
            </div>
        </form>
    </section>
</x-layouts.admin>
