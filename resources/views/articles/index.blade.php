<x-layouts.app title="Geçmiş">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Haber <span class="font-display font-normal italic text-gradient">arşivi</span></h1>
    <p class="mt-2 text-sm text-white/55">Görevlerinizin bulduğu tüm haberler, bağlantılarıyla birlikte.</p>

    <form method="GET" class="glass-strong mt-6 flex flex-col gap-3 !rounded-3xl p-3 sm:flex-row" role="search">
        <label for="q" class="sr-only">Başlıklarda ara</label>
        <input id="q" name="q" type="search" value="{{ $search }}" placeholder="Başlıklarda ara…" class="input !py-2.5">
        <label for="tracker" class="sr-only">Görev</label>
        <select id="tracker" name="tracker" class="input !py-2.5 sm:max-w-64">
            <option value="">Tüm görevler</option>
            @foreach ($trackers as $tracker)
                <option value="{{ $tracker->id }}" @selected($trackerId === $tracker->id)>{{ $tracker->query }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn-primary">Filtrele</button>
    </form>

    <div class="glass mt-6 p-3 sm:p-4">
        @if ($articles->isEmpty())
            <p class="px-4 py-12 text-center text-sm text-white/50">Gösterilecek haber yok.</p>
        @else
            <ul>
                @foreach ($articles as $article)
                    @include('partials.article-row', ['showTracker' => true])
                @endforeach
            </ul>
        @endif
    </div>
    {{ $articles->links() }}
</x-layouts.app>
