<x-layouts.admin title="Aktivite">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Aktivite <span class="text-white/40 tabular-nums">({{ number_format($logs->total(), 0, ',', '.') }})</span></h1>
    <p class="mt-1 text-sm text-white/50">Kullanıcıların yaptığı değişiklikler, tarihli aramaları ve PDF indirmeleri. Bu sayfayı yalnızca superadminler görür.</p>

    <form method="GET" class="glass-strong mt-6 flex gap-2 !rounded-3xl p-3" role="search">
        <label for="q" class="sr-only">E-posta veya işlem ara</label>
        <input id="q" name="q" type="search" value="{{ $search }}" placeholder="E-posta veya işlem (ör. trackers)…" class="input !py-2.5">
        <button class="btn-primary">Ara</button>
    </form>

    <div class="glass mt-6 px-5 pb-2">
        @include('admin.partials.activity-list', ['logs' => $logs, 'showUser' => true])
    </div>
    {{ $logs->links() }}
</x-layouts.admin>
