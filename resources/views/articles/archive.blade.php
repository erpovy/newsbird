<x-layouts.app title="Tarihli arama">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Geçmiş tarihli <span class="font-display font-normal italic text-gradient">haber araması</span></h1>
    <p class="mt-2 text-sm text-white/55">Güvenilir kaynaklarda, seçtiğiniz tarih aralığında yayımlanmış haberleri bulun. Aramalarınız sonuçlarıyla birlikte kaydedilir.</p>

    @if (! $isAllowed)
        <div class="glass-strong mt-6 p-8 text-center">
            <span class="chip !bg-cyan-300/20 !text-cyan-100">Premium</span>
            <p class="mt-4 text-sm text-white/70">Geçmiş tarihli haber araması Premium planda kullanılabilir.</p>
            <a href="{{ route('plans.index') }}" class="btn-primary mt-6 inline-flex">Planları incele</a>
        </div>
    @else
        <form method="GET" action="{{ route('articles.archive') }}" class="glass-strong mt-6 flex flex-col gap-3 !rounded-3xl p-3 sm:flex-row" role="search">
            <label for="q" class="sr-only">Aranacak ifade</label>
            <input id="q" name="q" type="search" value="{{ request('q', $current?->query ?? request('prefill')) }}" placeholder='Örn. merkez bankası faiz veya "Ahmet Yılmaz"' required maxlength="200" class="input !py-2.5" aria-describedby="q-help">
            <label for="from" class="sr-only">Başlangıç tarihi</label>
            <input id="from" name="from" type="date" value="{{ request('from', $current?->from_date->toDateString()) }}" max="{{ today()->toDateString() }}" required class="input !py-2.5 sm:max-w-44">
            <label for="to" class="sr-only">Bitiş tarihi</label>
            <input id="to" name="to" type="date" value="{{ request('to', $current?->to_date->toDateString()) }}" max="{{ today()->toDateString() }}" required class="input !py-2.5 sm:max-w-44">
            <button type="submit" class="btn-primary">Ara</button>
        </form>
        <p id="q-help" class="mt-2 px-3 text-xs text-white/45">Kişi veya kurum adlarını tırnak içinde yazın; tam ifade olarak aranır.</p>
        @if ($errors->any())
            <p class="field-error mt-3">{{ $errors->first() }}</p>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-12">
            <section class="glass p-3 sm:p-4 lg:col-span-8" aria-labelledby="results-heading">
                <h2 id="results-heading" class="px-3 pt-2 pb-3 text-sm font-semibold text-white/80">
                    @if ($current)
                        “{{ $current->query }}” · {{ $current->from_date->format('d.m.Y') }} – {{ $current->to_date->format('d.m.Y') }}
                        <span class="font-normal text-white/50">({{ number_format(count($current->results), 0, ',', '.') }} haber)</span>
                    @else
                        Sonuçlar
                    @endif
                </h2>
                @if (! $current)
                    <p class="px-4 py-12 text-center text-sm text-white/50">Arama yapın ya da kayıtlı bir aramayı açın.</p>
                @elseif ($current->articles()->isEmpty())
                    <p class="px-4 py-12 text-center text-sm text-white/50">Bu aralıkta haber bulunamadı.</p>
                @else
                    @if ($notice = $current->truncationNotice())
                        <p class="mx-3 mb-3 rounded-2xl bg-amber-300/10 px-4 py-3 text-sm text-amber-100" role="status">{{ $notice }}</p>
                    @endif
                    <div class="flex flex-wrap items-center justify-between gap-3 px-3 pb-3">
                        <a href="{{ route('articles.archive.pdf', $current) }}" class="btn-glass btn-sm inline-flex">PDF indir</a>
                        <nav aria-label="Sayfa başına haber" class="flex items-center gap-1 text-xs text-white/50">
                            <span class="mr-1">Sayfa başına</span>
                            @foreach ($perPageOptions as $option)
                                <a href="{{ route('articles.archive', ['saved' => $current->id, 'per_page' => $option]) }}" @if ($option === $perPage) aria-current="true" @endif
                                   @class(['rounded-full px-2.5 py-1 transition hover:bg-white/[0.06] focus-visible:outline-2 focus-visible:outline-aurora-cyan', 'bg-white/[0.1] font-semibold text-white' => $option === $perPage])>{{ $option }}</a>
                            @endforeach
                        </nav>
                    </div>
                    <ul>
                        @foreach ($articles as $article)
                            @include('partials.article-row')
                        @endforeach
                    </ul>
                    <div class="px-3">{{ $articles->links() }}</div>
                @endif
            </section>

            <aside class="glass p-3 sm:p-4 lg:col-span-4" aria-labelledby="saved-heading">
                <h2 id="saved-heading" class="px-3 pt-2 pb-3 text-sm font-semibold text-white/80">Kayıtlı aramalar</h2>
                @if ($savedSearches->isEmpty())
                    <p class="px-3 py-6 text-sm text-white/50">Henüz kayıtlı arama yok.</p>
                @else
                    <ul class="space-y-1">
                        @foreach ($savedSearches as $saved)
                            <li class="flex items-center gap-1">
                                <a href="{{ route('articles.archive', ['saved' => $saved->id]) }}" @if ($current?->is($saved)) aria-current="true" @endif
                                   @class(['block min-w-0 flex-1 rounded-2xl px-3 py-2.5 transition hover:bg-white/[0.06]', 'bg-white/[0.08]' => $current?->is($saved)])>
                                    <span class="block truncate text-sm font-medium text-white">“{{ $saved->query }}”</span>
                                    <span class="mt-0.5 block text-xs text-white/50">
                                        {{ $saved->from_date->format('d.m.Y') }} – {{ $saved->to_date->format('d.m.Y') }} · {{ number_format(count($saved->results), 0, ',', '.') }} haber
                                    </span>
                                </a>
                                <form method="POST" action="{{ route('articles.archive.destroy', $saved) }}" onsubmit="return confirm(@js('“'.$saved->query.'” araması ve sonuçları silinecek. Devam edilsin mi?'))">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="rounded-full p-2 text-white/40 transition hover:bg-white/[0.06] hover:text-rose-300 focus-visible:outline-2 focus-visible:outline-aurora-cyan" aria-label="“{{ $saved->query }}” aramasını sil">
                                        <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6"/></svg>
                                    </button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </aside>
        </div>
    @endif
</x-layouts.app>
