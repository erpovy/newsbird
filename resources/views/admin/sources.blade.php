<x-layouts.admin title="Kaynaklar">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Güvenilir kaynaklar</h1>
    <p class="mt-2 max-w-2xl text-sm text-white/55">Yalnızca bu listedeki alan adlarından gelen haberler kullanıcılara gösterilir. RSS adresi olan kaynaklar ayrıca doğrudan taranır. Geçmiş haber arşivi, kaynağın sitemap'lerinden doldurulur; sitemap adresi boş bırakılırsa robots.txt'den bulunur.</p>

    @php($failingCount = $sources->filter(fn ($source) => ($source->feed_url || $source->listing_url) && ! $source->isFeedHealthy())->count())
    @if ($failingCount > 0)
        <div role="alert" class="glass-strong mt-6 flex items-center gap-3 !rounded-2xl border border-rose-400/30 px-4 py-3 text-sm text-white">
            <span class="grid size-6 shrink-0 place-items-center rounded-full bg-rose-400/20 text-rose-300" aria-hidden="true">!</span>
            {{ $failingCount }} kaynağın RSS feed'i hata veriyor. Bu kaynaklardan yeni haber gelmiyor; RSS adresini kontrol edin.
        </div>
    @endif

    <form method="POST" action="{{ route('admin.sources.store') }}" class="glass-strong mt-6 grid gap-3 !rounded-3xl p-4 sm:grid-cols-[1fr_1fr_1.5fr_1.5fr_auto]">
        @csrf
        <div>
            <label for="name" class="sr-only">Ad</label>
            <input id="name" name="name" value="{{ old('name') }}" placeholder="Kaynak adı" required class="input !py-2.5">
            @error('name')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="domain" class="sr-only">Alan adı</label>
            <input id="domain" name="domain" value="{{ old('domain') }}" placeholder="ornek.com" required class="input !py-2.5">
            @error('domain')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="feed_url" class="sr-only">RSS adresi</label>
            <input id="feed_url" name="feed_url" type="url" value="{{ old('feed_url') }}" placeholder="RSS adresi (isteğe bağlı)" class="input !py-2.5">
            @error('feed_url')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <div>
            <label for="sitemap_url" class="sr-only">Sitemap adresi</label>
            <input id="sitemap_url" name="sitemap_url" type="url" value="{{ old('sitemap_url') }}" placeholder="Sitemap adresi (isteğe bağlı)" class="input !py-2.5">
            @error('sitemap_url')<p class="field-error">{{ $message }}</p>@enderror
        </div>
        <button type="submit" class="btn-primary">Ekle</button>
    </form>

    <div class="glass mt-6 overflow-x-auto p-2">
        <table class="w-full text-left text-sm">
            <thead class="text-[11px] tracking-wide text-white/50 uppercase">
                <tr><th class="px-4 py-3">Kaynak</th><th class="px-4 py-3">Alan adı</th><th class="px-4 py-3">RSS</th><th class="px-4 py-3">Feed sağlığı</th><th class="px-4 py-3">Arşiv</th><th class="px-4 py-3">Durum</th><th class="px-4 py-3"><span class="sr-only">İşlemler</span></th></tr>
            </thead>
            <tbody class="divide-y divide-white/[0.06]">
                @foreach ($sources as $source)
                    <tr>
                        <td class="px-4 py-3 font-medium text-white">{{ $source->name }}</td>
                        <td class="px-4 py-3 text-white/70">{{ $source->domain }}</td>
                        <td class="max-w-56 truncate px-4 py-3 text-xs text-white/50">{{ $source->feed_url ?? $source->listing_url ?? '—' }}</td>
                        <td class="px-4 py-3 text-xs">
                            @if (! $source->feed_url && ! $source->listing_url)
                                <span class="text-white/40">—</span>
                            @elseif (! $source->isFeedHealthy())
                                <span class="font-semibold text-rose-300">{{ $source->feed_failures }} kez başarısız</span>
                                <span class="block max-w-56 truncate text-white/50" title="{{ $source->feed_error }}">{{ $source->feed_error }}</span>
                                <span class="block text-white/40">Son başarılı: {{ $source->feed_ok_at?->diffForHumans() ?? 'hiç' }}</span>
                            @elseif ($source->feed_ok_at)
                                <span class="text-emerald-300">Çalışıyor</span>
                                <span class="block text-white/40">{{ $source->feed_ok_at->diffForHumans() }}</span>
                            @else
                                <span class="text-white/40">Henüz taranmadı</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-xs">
                            @if (! $source->crawl_sitemaps)
                                <span class="text-white/40">Taranmıyor</span>
                            @elseif ($source->sitemap_files_count === 0)
                                <span class="text-white/40">Henüz taranmadı</span>
                            @else
                                <span class="text-white/70">{{ $source->crawled_sitemap_files_count }} / {{ $source->sitemap_files_count }} sitemap</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span @class(['chip', 'chip-live' => $source->is_active, 'chip-paused' => ! $source->is_active])>{{ $source->is_active ? 'Aktif' : 'Kapalı' }}</span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex justify-end gap-1.5">
                                <form method="POST" action="{{ route('admin.sources.update', $source) }}">
                                    @csrf @method('PATCH')
                                    <button class="btn-glass btn-sm">{{ $source->is_active ? 'Kapat' : 'Aç' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.sources.destroy', $source) }}" onsubmit="return confirm('{{ $source->name }} silinsin mi?')">
                                    @csrf @method('DELETE')
                                    <button class="btn-danger btn-sm">Sil</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-layouts.admin>
