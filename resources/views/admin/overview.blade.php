<x-layouts.admin title="Genel bakış">
    @php
        $lira = fn (int $kurus): string => number_format($kurus / 100, 0, ',', '.').' ₺';
        $maxCount = max(1, $planCounts->max('users_count'));
    @endphp

    <h1 class="text-3xl font-semibold tracking-tight text-white">Genel bakış</h1>
    <p class="mt-2 text-sm text-white/55">Gelir, abonelik ve sistem sağlığı. "Son 30 gün" değerleri bugünden geriye sayılır.</p>

    @if ($stats['failingFeeds'] > 0)
        <a href="{{ route('admin.sources.index') }}" role="alert" class="glass-strong mt-6 flex items-center gap-3 !rounded-2xl border border-rose-400/30 px-4 py-3 text-sm text-white hover:bg-white/5">
            <span class="grid size-6 shrink-0 place-items-center rounded-full bg-rose-400/20 text-rose-300" aria-hidden="true">!</span>
            {{ $stats['failingFeeds'] }} kaynağın RSS feed'i hata veriyor. Kaynaklara git →
        </a>
    @endif

    @php
        $tiles = [
            ['Aylık yinelenen gelir (MRR)', $lira($stats['mrr']), $stats['activeSubscriptions'].' aktif abonelik'],
            ['Son 30 gün tahsilat', $lira($stats['revenueLast30Days']), $stats['failedPaymentsLast30Days'].' başarısız ödeme'],
            ['Kullanıcılar', number_format($stats['users'], 0, ',', '.'), '+'.$stats['newUsersLast30Days'].' son 30 günde'],
            ['Aktif takipler', number_format($stats['activeTrackers'], 0, ',', '.'), 'Çalışan arama görevleri'],
        ];
    @endphp
    <dl class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($tiles as [$label, $value, $hint])
            <div class="glass p-5">
                <dt class="text-xs tracking-wide text-white/50 uppercase">{{ $label }}</dt>
                <dd class="mt-2 text-3xl font-semibold tracking-tight text-white tabular-nums">{{ $value }}</dd>
                <dd class="mt-1 text-xs text-white/50">{{ $hint }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="glass p-6" aria-labelledby="subscriptions-heading">
            <h2 id="subscriptions-heading" class="text-lg font-semibold text-white">Abonelikler</h2>
            <dl class="mt-4 divide-y divide-white/[0.06] text-sm">
                @foreach ([
                    ['Aktif', $stats['activeSubscriptions'], 'Her ay yenileniyor'],
                    ['İptal edildi', $stats['canceledSubscriptions'], 'Dönem sonuna kadar açık, yenilenmeyecek'],
                    ['Ödeme alınamadı', $stats['unpaidSubscriptions'], 'Ücretsiz plana düştü'],
                    ['Son 30 günde iptal', $stats['cancellationsLast30Days'], 'Kullanıcının iptal ettiği abonelikler'],
                ] as [$label, $count, $hint])
                    <div class="flex items-baseline justify-between gap-4 py-3">
                        <dt>
                            <span class="text-white">{{ $label }}</span>
                            <span class="block text-xs text-white/45">{{ $hint }}</span>
                        </dt>
                        <dd class="text-xl font-semibold text-white tabular-nums">{{ $count }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        <section class="glass p-6" aria-labelledby="plans-heading">
            <h2 id="plans-heading" class="text-lg font-semibold text-white">Plana göre kullanıcılar</h2>
            <ul class="mt-4 space-y-4 text-sm">
                @foreach ($planCounts as $plan)
                    <li>
                        <div class="flex justify-between">
                            <span class="text-white">{{ $plan->name }} @if ($plan->price_monthly > 0)<span class="text-white/45">· {{ $plan->formattedPrice() }}</span>@endif</span>
                            <span class="font-semibold text-white tabular-nums">{{ $plan->users_count }}</span>
                        </div>
                        <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-white/[0.06]" aria-hidden="true">
                            <div class="h-full rounded-full bg-cyan-300/70" style="width: {{ round($plan->users_count / $maxCount * 100) }}%"></div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>
</x-layouts.admin>
