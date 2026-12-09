<x-layouts.app title="Planlar">
    <h1 class="text-3xl font-semibold tracking-tight text-white">Planınızı <span class="font-display font-normal italic text-gradient">seçin</span></h1>
    <p class="mt-2 text-sm text-white/55">
        Şu an <strong class="text-white">{{ $currentPlan->name }}</strong> planındasınız · {{ $trackerCount }} / {{ $currentPlan->max_trackers }} görev kullanılıyor.
    </p>

    @if (auth()->user()->isTeamGuest())
        <p class="glass mt-6 !rounded-3xl px-5 py-4 text-sm text-white/75">
            <strong class="text-white">{{ auth()->user()->team->name }}</strong> takımındasınız; planı takım sahibi
            ({{ auth()->user()->team->owner->name }}) yönetir.
        </p>
    @endif

    @if ($latestSubscription)
        <section class="glass mt-6 flex flex-wrap items-center gap-4 !rounded-3xl px-5 py-4" aria-label="Abonelik durumu">
            <div class="min-w-0 flex-1 text-sm">
                <p class="font-semibold text-white">{{ $latestSubscription->plan->name }} aboneliği · {{ $latestSubscription->status->label() }}</p>
                <p class="mt-0.5 text-white/55">
                    @switch($latestSubscription->status)
                        @case(\App\Enums\SubscriptionStatus::Active)
                            Sonraki ödeme yaklaşık {{ $latestSubscription->current_period_end?->subDay()->format('d.m.Y') }} tarihinde kartınızdan otomatik çekilecek.
                            @break
                        @case(\App\Enums\SubscriptionStatus::Canceled)
                            Özellikler {{ $latestSubscription->current_period_end?->format('d.m.Y') }} tarihine kadar açık kalacak.
                            @break
                        @case(\App\Enums\SubscriptionStatus::Unpaid)
                            Son ödeme alınamadı. Yeniden abone olarak planınızı geri açabilirsiniz.
                            @break
                        @default
                            Abonelik sona erdi.
                    @endswitch
                </p>
            </div>
            @if ($activeSubscription)
                <form method="POST" action="{{ route('billing.cancel') }}" onsubmit="return confirm('Abonelik iptal edilsin mi? Ödenmiş dönemin sonuna kadar özellikler açık kalır.')">
                    @csrf
                    <button type="submit" class="btn-danger btn-sm">Aboneliği iptal et</button>
                </form>
            @endif
        </section>
    @endif

    <div class="mt-10 grid gap-6 md:grid-cols-2 xl:grid-cols-4">
        @foreach ($plans as $plan)
            @php
                $isCurrent = $plan->id === $currentPlan->id;
                $cta = match (true) {
                    $isCurrent => '<span class="btn-glass w-full opacity-70">Mevcut planınız</span>',
                    ! $plan->isPurchasable(), auth()->user()->isTeamGuest() => '',
                    $activeSubscription !== null => '<form method="POST" action="'.e(route('billing.upgrade', $plan)).'" onsubmit="return confirm(\''.e($plan->name).' planına geçilsin mi? Yeni ücret hemen geçerli olur.\')">'.csrf_field().'<button type="submit" class="btn-primary w-full">'.e($plan->name).' plana geç</button></form>',
                    default => '<a href="'.e(route('billing.checkout', $plan)).'" class="btn-primary w-full">Abone ol</a>',
                };
            @endphp
            @include('partials.plan-card', ['featured' => $plan->slug === 'pro', 'cta' => new \Illuminate\Support\HtmlString($cta)])
        @endforeach
    </div>
    <p class="mt-6 text-center text-xs text-white/45">Ödemeler iyzico ile alınır ve her ay otomatik yenilenir. İstediğiniz zaman iptal edebilirsiniz.</p>

    @if ($payments->isNotEmpty())
        <section class="glass mt-10 overflow-x-auto p-2" aria-labelledby="payments-heading">
            <h2 id="payments-heading" class="px-4 pt-3 text-lg font-semibold text-white">Ödeme geçmişi</h2>
            <table class="mt-2 w-full text-left text-sm">
                <thead class="text-[11px] tracking-wide text-white/50 uppercase">
                    <tr><th class="px-4 py-3">Tarih</th><th class="px-4 py-3">Plan</th><th class="px-4 py-3">Tutar</th><th class="px-4 py-3">Durum</th></tr>
                </thead>
                <tbody class="divide-y divide-white/[0.06]">
                    @foreach ($payments as $payment)
                        <tr>
                            <td class="px-4 py-3 text-white/70">{{ $payment->created_at->format('d.m.Y') }}</td>
                            <td class="px-4 py-3 font-medium text-white">{{ $payment->plan_name }}</td>
                            <td class="px-4 py-3 text-white/70">{{ $payment->formattedAmount() }}</td>
                            <td class="px-4 py-3">
                                <span @class(['chip', 'chip-live' => $payment->status === \App\Enums\PaymentStatus::Paid, 'chip-paused' => $payment->status !== \App\Enums\PaymentStatus::Paid])>{{ $payment->status->label() }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="px-4 pt-2 pb-3 text-xs text-white/45">Bu liste ödeme kayıtlarınızı gösterir; resmi fatura yerine geçmez.</p>
        </section>
    @endif
</x-layouts.app>
