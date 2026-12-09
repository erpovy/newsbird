<x-layouts.admin title="Havaleler">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Banka havaleleri</h1>
    <p class="mt-2 max-w-2xl text-sm text-white/55">
        Hesabınıza gelen havalenin açıklamasındaki kodu ve tutarı eşleştirip onaylayın. Onaylanınca plan, ödenen ay kadar açılır; süre bitince ücretsiz plana dönülür.
    </p>

    <section class="glass mt-6 overflow-x-auto p-2" aria-labelledby="pending-heading">
        <h2 id="pending-heading" class="px-3 pt-3 font-semibold text-white">Onay bekleyenler ({{ $pending->count() }})</h2>
        @if ($pending->isEmpty())
            <p class="px-3 py-4 text-sm text-white/55">Bekleyen havale yok.</p>
        @else
            <table class="mt-2 w-full text-left text-sm">
                <thead class="text-xs tracking-wide text-white/45 uppercase">
                    <tr><th class="px-3 py-2">Kod</th><th class="px-3 py-2">Kullanıcı</th><th class="px-3 py-2">Plan</th><th class="px-3 py-2">Tutar</th><th class="px-3 py-2">Tarih</th><th class="px-3 py-2"></th></tr>
                </thead>
                <tbody class="divide-y divide-white/5">
                    @foreach ($pending as $order)
                        <tr>
                            <td class="px-3 py-3 font-mono font-semibold text-white">{{ $order->bank_reference }}</td>
                            <td class="px-3 py-3 text-white/80">{{ $order->user->name }}<br><span class="text-xs text-white/50">{{ $order->user->email }}</span></td>
                            <td class="px-3 py-3 text-white/80">{{ $order->plan->name }} · {{ $order->months }} ay</td>
                            <td class="px-3 py-3 font-semibold text-white">{{ number_format($order->amount / 100, 0, ',', '.') }} ₺</td>
                            <td class="px-3 py-3 text-white/60">{{ $order->created_at->format('d.m.Y H:i') }}</td>
                            <td class="px-3 py-3">
                                <div class="flex justify-end gap-2">
                                    <form method="POST" action="{{ route('admin.bank-transfers.approve', $order) }}" onsubmit="return confirm('{{ $order->bank_reference }} onaylansın mı? Plan hemen açılır.')">
                                        @csrf
                                        <button type="submit" class="btn-primary btn-sm">Onayla</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.bank-transfers.reject', $order) }}" onsubmit="return confirm('{{ $order->bank_reference }} reddedilsin mi?')">
                                        @csrf
                                        <button type="submit" class="btn-danger btn-sm">Reddet</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>

    @if ($recent->isNotEmpty())
        <section class="glass mt-6 overflow-x-auto p-2" aria-labelledby="recent-heading">
            <h2 id="recent-heading" class="px-3 pt-3 font-semibold text-white">Son işlemler</h2>
            <table class="mt-2 w-full text-left text-sm">
                <tbody class="divide-y divide-white/5">
                    @foreach ($recent as $order)
                        <tr>
                            <td class="px-3 py-3 font-mono text-white/80">{{ $order->bank_reference }}</td>
                            <td class="px-3 py-3 text-white/70">{{ $order->user->email }}</td>
                            <td class="px-3 py-3 text-white/70">{{ $order->plan->name }} · {{ $order->months }} ay · {{ number_format($order->amount / 100, 0, ',', '.') }} ₺</td>
                            <td class="px-3 py-3 text-white/60">
                                {{ $order->status->label() }}
                                @if ($order->status === \App\Enums\SubscriptionStatus::Active)
                                    · {{ $order->current_period_end?->format('d.m.Y') }} tarihine kadar
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>
    @endif
</x-layouts.admin>
