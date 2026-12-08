<x-layouts.app title="Tarihli arama">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Geçmiş tarihli <span class="font-display font-normal italic text-gradient">haber araması</span></h1>
    <p class="mt-2 text-sm text-white/55">Güvenilir kaynaklarda, seçtiğiniz tarih aralığında yayımlanmış haberleri bulun.</p>

    @if (! $isPremium)
        <div class="glass-strong mt-6 p-8 text-center">
            <span class="chip !bg-cyan-300/20 !text-cyan-100">Premium</span>
            <p class="mt-4 text-sm text-white/70">Geçmiş tarihli haber araması ücretli planlarda kullanılabilir.</p>
            <a href="{{ route('plans.index') }}" class="btn-primary mt-6 inline-flex">Planları incele</a>
        </div>
    @else
        <form method="GET" class="glass-strong mt-6 flex flex-col gap-3 !rounded-3xl p-3 sm:flex-row" role="search">
            <label for="q" class="sr-only">Aranacak ifade</label>
            <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Örn. merkez bankası faiz" required maxlength="200" class="input !py-2.5">
            <label for="from" class="sr-only">Başlangıç tarihi</label>
            <input id="from" name="from" type="date" value="{{ request('from') }}" max="{{ today()->toDateString() }}" required class="input !py-2.5 sm:max-w-44">
            <label for="to" class="sr-only">Bitiş tarihi</label>
            <input id="to" name="to" type="date" value="{{ request('to') }}" max="{{ today()->toDateString() }}" required class="input !py-2.5 sm:max-w-44">
            <button type="submit" class="btn-primary">Ara</button>
        </form>
        @if ($errors->any())
            <p class="field-error mt-3">{{ $errors->first() }}</p>
        @endif

        @if ($articles !== null)
            <div class="glass mt-6 p-3 sm:p-4">
                @if ($articles->isEmpty())
                    <p class="px-4 py-12 text-center text-sm text-white/50">Bu aralıkta haber bulunamadı.</p>
                @else
                    <ul>
                        @foreach ($articles as $article)
                            @include('partials.article-row')
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif
    @endif
</x-layouts.app>
