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
</x-layouts.admin>
